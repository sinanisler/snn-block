<?php
/**
 * Global classes: named style sets that any block can carry, as Bricks has them (bricks_global_classes).
 *
 * Store: one option, snn_global_classes = array(
 *   'classes'    => array( array( 'id' => 'k3x9ab', 'name' => 'card', 'category' => '<category id>', 'locked' => false,
 *                         'style' => array( 'base' => ..., 'tablet' => ..., 'mobile' => ..., 'css' => '', 'states' => ... ) ) ),
 *   'categories' => array( array( 'id' => 'c1a2b3', 'name' => 'Cards' ) ),
 *   'trash'      => array( array( 'class' => <a class as above>, 'deleted' => <unix time>, 'user' => <user id> ) ),
 *   'log'        => array( array( 't' => <unix time>, 'user' => <user id>, 'action' => 'created', 'id' => ..., 'name' => ..., 'detail' => '' ) ),
 * )
 * Trash: deleting a class moves it to the trash and leaves the blocks alone: their id prints nothing until the class is
 * restored (same id, so every page gets it back) or deleted forever. The log is written here, on save, by comparing the
 * old store with the new one (log_changes()); a log sent by the editor is ignored.
 * The style of a class has the shape of a style layer (SNN_Style::clean_state()): the Style values of the base and of each
 * view, custom CSS (%root% is the class), and the element states (hover, focus ...), each a layer of its own.
 *
 * A block keeps the ids of its classes in the globalClasses attribute, in their order. A class keeps its id when it is
 * renamed, so a rename changes every page at once and nothing on a page has to be saved again.
 *
 * The option is a site setting in the REST API (show_in_rest), so the editor edits it as the core 'root/site' entity: an
 * edit is one undo step, and the page's Save button saves the classes with the page (WordPress lists them in its save
 * panel). Only a user who can edit the global styles may write it.
 *
 * Front end: a page prints the rules of the classes its blocks use, once, before the blocks' own rules (style-sheet.php).
 * A class rule is one class (.card, 0-1-0); a block's own rule is its class twice (0-2-0), so the block's own values win
 * over its classes, as an element's ID style wins over a class in Bricks. The values a block only has from its defaults
 * (a Section is flex) are written weaker than a class on a block with classes (see SNN_Block_Render::element()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Global_Classes {

	const OPTION         = 'snn_global_classes';
	const MAX_CLASSES    = 2000;
	const MAX_CATEGORIES = 100;
	const MAX_TRASH      = 200;
	const MAX_LOG        = 200;
	const LOG_ACTIONS    = array( 'created', 'renamed', 'styles', 'locked', 'unlocked', 'category', 'trashed', 'restored', 'deleted' );

	/** Names a class may not have: the theme's own prefixes and WordPress's. */
	const RESERVED = array( 'snn-', 'wp-', 'has-', 'is-layout-', 'wp_' );

	/** The classes the current page uses: id => true (their rules are printed once). */
	private static $printed = array();

	/** The cleaned store, kept for the request. */
	private static $cache = null;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_setting' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		// Only users who may edit the global styles may change the classes (the REST settings route checks manage_options too).
		add_filter( 'pre_update_option_' . self::OPTION, array( __CLASS__, 'guard' ), 10, 2 );
	}

	/** The setting: an object, cleaned by clean(). The schema is open: clean() is the check. */
	public static function register_setting() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		register_setting(
			'snn',
			self::OPTION,
			array(
				'type'              => 'object',
				'label'             => __( 'Global classes', 'snn' ),
				'description'       => __( 'The global classes of the SNN Block theme.', 'snn' ),
				'default'           => self::empty_store(),
				'sanitize_callback' => array( __CLASS__, 'clean' ),
				'show_in_rest'      => array(
					'schema' => array(
						'title'                => __( 'Global classes', 'snn' ),
						'type'                 => 'object',
						'additionalProperties' => true,
						'properties'           => array(
							'classes'    => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'additionalProperties' => true ) ),
							'categories' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'additionalProperties' => true ) ),
							'trash'      => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'additionalProperties' => true ) ),
							'log'        => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'additionalProperties' => true ) ),
						),
					),
				),
			)
		);
	}

	/** GET snn/v1/global-classes/usage: where each class is used (the manager's counts). */
	public static function register_routes() {
		register_rest_route(
			'snn/v1',
			'/global-classes/usage',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( 'SNN_Global_Styles', 'can_edit' ),
				'callback'            => function () {
					$out = array();
					foreach ( self::usage() as $id => $posts ) {
						foreach ( $posts as $post_id => $title ) {
							$out[ $id ][] = array(
								'id'    => $post_id,
								'title' => '' !== $title ? $title : '#' . $post_id,
								'edit'  => get_edit_post_link( $post_id, 'raw' ),
							);
						}
					}
					return (object) $out;
				},
			)
		);
	}

	/** A write by someone who may not edit the global styles keeps the old value. */
	public static function guard( $value, $old ) {
		if ( did_action( 'init' ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! SNN_Global_Styles::can_edit() ) {
			return $old;
		}
		return self::log_changes( $value, $old );
	}

	/**
	 * The new store with its log: the old log, then one entry per change between the old store and the new one. A class
	 * that leaves the list is 'trashed' when it is in the new trash, else 'deleted' (for good); one that leaves the trash
	 * without coming back to the list is 'deleted'; one that comes back from the trash is 'restored'.
	 */
	public static function log_changes( $value, $old ) {
		$new  = self::clean( $value );
		$prev = self::clean( is_array( $old ) ? $old : array() );
		$user = get_current_user_id();
		$now  = time();
		$map  = function ( array $list ) {
			$out = array();
			foreach ( $list as $c ) {
				$out[ $c['id'] ] = $c;
			}
			return $out;
		};
		$trash_map = function ( array $list ) {
			$out = array();
			foreach ( $list as $t ) {
				$out[ $t['class']['id'] ] = $t['class'];
			}
			return $out;
		};
		$was     = $map( $prev['classes'] );
		$is      = $map( $new['classes'] );
		$was_bin = $trash_map( $prev['trash'] );
		$is_bin  = $trash_map( $new['trash'] );
		$cats    = array();
		foreach ( $new['categories'] as $cat ) {
			$cats[ $cat['id'] ] = $cat['name'];
		}
		$entries = array();
		$who     = $user ? get_userdata( $user ) : null;
		$by      = $who ? $who->display_name : '';
		$add     = function ( $action, $c, $detail = '' ) use ( &$entries, $user, $by, $now ) {
			$entries[] = array(
				't'      => $now,
				'user'   => $user,
				'by'     => $by,
				'action' => $action,
				'id'     => $c['id'],
				'name'   => $c['name'],
				'detail' => $detail,
			);
		};
		foreach ( $is as $id => $c ) {
			if ( ! isset( $was[ $id ] ) ) {
				$add( isset( $was_bin[ $id ] ) ? 'restored' : 'created', $c );
				continue;
			}
			$o = $was[ $id ];
			if ( $o['name'] !== $c['name'] ) {
				$add( 'renamed', $c, '.' . $o['name'] . ' → .' . $c['name'] );
			}
			if ( $o['locked'] !== $c['locked'] ) {
				$add( $c['locked'] ? 'locked' : 'unlocked', $c );
			}
			if ( $o['category'] !== $c['category'] ) {
				$add( 'category', $c, $cats[ $c['category'] ] ?? '' );
			}
			$changed = self::style_diff( $o['style'], $c['style'] );
			if ( $changed ) {
				$add( 'styles', $c, implode( ', ', $changed ) );
			}
		}
		foreach ( $was as $id => $c ) {
			if ( ! isset( $is[ $id ] ) ) {
				$add( isset( $is_bin[ $id ] ) ? 'trashed' : 'deleted', $c );
			}
		}
		foreach ( $was_bin as $id => $c ) {
			if ( ! isset( $is_bin[ $id ] ) && ! isset( $is[ $id ] ) ) {
				$add( 'deleted', $c );
			}
		}
		$new['log'] = array_slice( array_merge( $prev['log'], $entries ), -self::MAX_LOG );
		return $new;
	}

	/** The parts of a class style that differ: the keys of base/tablet/mobile (with the view), 'custom CSS', 'state: hover'. */
	public static function style_diff( array $a, array $b ) {
		$out = array();
		$names = SNN_Global_Styles::view_names();
		foreach ( SNN_Style::state_levels() as $level ) {
			$suffix = 'base' === $level ? '' : ' (' . ( in_array( $level, array( 'tablet', 'mobile' ), true ) ? $level : $names[ $level ] ) . ')';
			$x = $a[ $level ] ?? array();
			$y = $b[ $level ] ?? array();
			foreach ( array_unique( array_merge( array_keys( $x ), array_keys( $y ) ) ) as $k ) {
				if ( ( $x[ $k ] ?? null ) !== ( $y[ $k ] ?? null ) ) {
					$out[] = $k . $suffix;
				}
			}
		}
		if ( ( $a['css'] ?? '' ) !== ( $b['css'] ?? '' ) ) {
			$out[] = 'custom CSS';
		}
		$sa = $a['states'] ?? array();
		$sb = $b['states'] ?? array();
		foreach ( array_unique( array_merge( array_keys( $sa ), array_keys( $sb ) ) ) as $k ) {
			if ( ( $sa[ $k ] ?? null ) !== ( $sb[ $k ] ?? null ) ) {
				$out[] = 'state: ' . $k;
			}
		}
		return array_slice( $out, 0, 12 );
	}

	public static function flush() {
		self::$cache = null;
	}

	public static function empty_store() {
		return array(
			'classes'    => array(),
			'categories' => array(),
			'trash'      => array(),
			'log'        => array(),
		);
	}

	/* ------------------------------------------------------------------
	 * Store
	 * ---------------------------------------------------------------- */

	/** The store, cleaned. */
	public static function get() {
		if ( null === self::$cache ) {
			self::$cache = self::clean( get_option( self::OPTION, self::empty_store() ) );
		}
		return self::$cache;
	}

	/** The classes by id. */
	public static function by_id() {
		$out = array();
		foreach ( self::get()['classes'] as $class ) {
			$out[ $class['id'] ] = $class;
		}
		return $out;
	}

	/** Writes the store (cleaned). For the tests and the MCP; the editor writes through the REST settings route. */
	public static function save( $value ) {
		update_option( self::OPTION, self::clean( $value ), true );
		// The stored value: guard() has added the log (or kept the old store for a user who may not write it).
		self::$cache = self::clean( get_option( self::OPTION, self::empty_store() ) );
		return self::$cache;
	}

	/** A new id: 6 lowercase letters and digits, not one of $taken. */
	public static function new_id( array $taken = array() ) {
		do {
			$id = substr( str_shuffle( str_repeat( 'abcdefghijklmnopqrstuvwxyz0123456789', 2 ) ), 0, 6 );
		} while ( isset( $taken[ $id ] ) || ctype_digit( $id[0] ) );
		return $id;
	}

	/** An id as a store keeps it: 4 to 16 lowercase letters, digits, - and _. '' for anything else. */
	public static function clean_id( $value ) {
		return is_string( $value ) && preg_match( '/^[a-z0-9_-]{4,16}$/', $value ) ? $value : '';
	}

	/**
	 * A class name: a CSS identifier of up to 64 characters (a leading dot is dropped), not one of the reserved prefixes.
	 * '' for anything else.
	 */
	public static function clean_name( $value ) {
		$value = is_string( $value ) ? ltrim( trim( $value ), '.' ) : '';
		if ( ! preg_match( '/^-?[_a-zA-Z][_a-zA-Z0-9-]{0,63}$/', $value ) ) {
			return '';
		}
		foreach ( self::RESERVED as $prefix ) {
			if ( 0 === stripos( $value, $prefix ) ) {
				return '';
			}
		}
		return $value;
	}

	/**
	 * The store, cleaned: classes with a good, unique id and name (a repeat is dropped), a known category or none, the lock
	 * flag, and the style as a layer (clean_style()); categories with a good, unique id and a name.
	 */
	public static function clean( $value ) {
		$value = is_array( $value ) ? $value : array();
		$out   = self::empty_store();

		$cat_ids = array();
		foreach ( is_array( $value['categories'] ?? null ) ? $value['categories'] : array() as $cat ) {
			if ( ! is_array( $cat ) || count( $out['categories'] ) >= self::MAX_CATEGORIES ) {
				continue;
			}
			$id   = self::clean_id( $cat['id'] ?? '' );
			$name = is_scalar( $cat['name'] ?? null ) ? mb_substr( sanitize_text_field( (string) $cat['name'] ), 0, 60 ) : '';
			if ( '' === $id || '' === $name || isset( $cat_ids[ $id ] ) ) {
				continue;
			}
			$cat_ids[ $id ]        = true;
			$out['categories'][] = array(
				'id'   => $id,
				'name' => $name,
			);
		}

		$ids   = array();
		$names = array();
		foreach ( is_array( $value['classes'] ?? null ) ? $value['classes'] : array() as $class ) {
			if ( ! is_array( $class ) || count( $out['classes'] ) >= self::MAX_CLASSES ) {
				continue;
			}
			$name = self::clean_name( $class['name'] ?? '' );
			if ( '' === $name || isset( $names[ strtolower( $name ) ] ) ) {
				continue;
			}
			$id = self::clean_id( $class['id'] ?? '' );
			if ( '' === $id || isset( $ids[ $id ] ) ) {
				$id = self::new_id( $ids );
			}
			$cat                         = self::clean_id( $class['category'] ?? '' );
			$ids[ $id ]                  = true;
			$names[ strtolower( $name ) ] = true;
			$out['classes'][]            = array(
				'id'       => $id,
				'name'     => $name,
				'category' => isset( $cat_ids[ $cat ] ) ? $cat : '',
				'locked'   => ! empty( $class['locked'] ) && 'false' !== $class['locked'],
				'style'    => self::clean_style( $class['style'] ?? array() ),
			);
		}

		// Trash: whole classes with their id (unique, not one of a live class), newest last. Names may repeat a live name.
		foreach ( is_array( $value['trash'] ?? null ) ? $value['trash'] : array() as $item ) {
			$class = is_array( $item ) && is_array( $item['class'] ?? null ) ? $item['class'] : null;
			$id    = $class ? self::clean_id( $class['id'] ?? '' ) : '';
			$name  = $class ? self::clean_name( $class['name'] ?? '' ) : '';
			if ( '' === $id || '' === $name || isset( $ids[ $id ] ) ) {
				continue;
			}
			$ids[ $id ]     = true;
			$cat            = self::clean_id( $class['category'] ?? '' );
			$out['trash'][] = array(
				'class'   => array(
					'id'       => $id,
					'name'     => $name,
					'category' => isset( $cat_ids[ $cat ] ) ? $cat : '',
					'locked'   => false,
					'style'    => self::clean_style( $class['style'] ?? array() ),
				),
				'deleted' => max( 0, (int) ( $item['deleted'] ?? 0 ) ),
				'user'    => max( 0, (int) ( $item['user'] ?? 0 ) ),
			);
		}
		$out['trash'] = array_slice( $out['trash'], -self::MAX_TRASH );

		foreach ( is_array( $value['log'] ?? null ) ? $value['log'] : array() as $e ) {
			if ( ! is_array( $e ) || ! in_array( $e['action'] ?? '', self::LOG_ACTIONS, true ) ) {
				continue;
			}
			$out['log'][] = array(
				't'      => max( 0, (int) ( $e['t'] ?? 0 ) ),
				'user'   => max( 0, (int) ( $e['user'] ?? 0 ) ),
				'by'     => is_scalar( $e['by'] ?? null ) ? mb_substr( sanitize_text_field( (string) $e['by'] ), 0, 60 ) : '',
				'action' => $e['action'],
				'id'     => self::clean_id( $e['id'] ?? '' ),
				'name'   => self::clean_name( $e['name'] ?? '' ),
				'detail' => is_scalar( $e['detail'] ?? null ) ? mb_substr( sanitize_text_field( (string) $e['detail'] ), 0, 200 ) : '',
			);
		}
		$out['log'] = array_slice( $out['log'], -self::MAX_LOG );
		return $out;
	}

	/**
	 * A class's style: a layer (base, tablet, mobile, css) and its element states. The class states of a block (a state
	 * while another class is present) are not part of a class.
	 */
	public static function clean_style( $value ) {
		$value  = is_array( $value ) ? $value : array();
		$out    = SNN_Style::clean_state( $value );
		$states = array();
		foreach ( SNN_Style::clean_states( $value['states'] ?? array() ) as $id => $state ) {
			if ( ! SNN_Style::is_custom_state( $id ) ) {
				$states[ $id ] = $state;
			}
		}
		if ( $states ) {
			$out['states'] = $states;
		}
		return $out;
	}

	/** A block's globalClasses attribute, cleaned: a list of ids, each once, at most 32. */
	public static function clean_attribute( $value ) {
		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $id ) {
			$id = self::clean_id( $id );
			if ( '' !== $id && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
			if ( count( $out ) >= 32 ) {
				break;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * CSS
	 * ---------------------------------------------------------------- */

	/**
	 * The declarations of a class level: only the properties the class sets. The table writes a default for a few rows when
	 * their key is empty (display block, flex direction row, flex wrap nowrap); a class that does not set those must not
	 * write them, or it would undo the block's own layout. A class that sets a flex or grid value without a display (the
	 * block is flex or grid by itself) gets those values too: the table is read as flex and as grid.
	 *
	 * @return string[] "property:value" strings.
	 */
	public static function declarations( array $values ) {
		$defaulted = self::defaulted_properties();
		$sets      = array();
		foreach ( $values as $key => $v ) {
			if ( is_scalar( $v ) && '' !== (string) $v ) {
				$sets[ $key ] = true;
			}
		}
		$passes = empty( $sets['display'] )
			? array( array_merge( $values, array( 'display' => 'flex' ) ), array_merge( $values, array( 'display' => 'grid' ) ), array_merge( $values, array( 'display' => 'block' ) ) )
			: array( $values );
		$out  = array();
		$seen = array();
		foreach ( $passes as $pass ) {
			foreach ( SNN_Style_Props::declarations( $pass, array(), true ) as $decl ) {
				$prop = strstr( $decl, ':', true );
				if ( isset( $defaulted[ $prop ] ) && empty( $sets[ $defaulted[ $prop ] ] ) ) {
					continue;
				}
				if ( ! isset( $seen[ $decl ] ) ) {
					$seen[ $decl ] = true;
					$out[]         = $decl;
				}
			}
		}
		// A class that makes a grid: the block type's own align (a Container starts its items) is for flex boxes only.
		if ( in_array( $values['display'] ?? '', array( 'grid', 'inline-grid' ), true ) && empty( $sets['alignItems'] ) ) {
			$out[] = 'align-items:normal';
		}
		return $out;
	}

	/** CSS property => table key, for the rows that write a default when their key is empty. */
	public static function defaulted_properties() {
		$out = array();
		foreach ( SNN_Style_Props::TABLE as $key => $spec ) {
			if ( null !== $spec[0] && isset( $spec[3]['default'] ) ) {
				$out[ $spec[0] ] = $key;
			}
		}
		return $out;
	}

	/**
	 * The CSS of one class: its base rule, each view's media rule (only the properties that change from the layer above),
	 * the overlay (::before), its states, and its custom CSS. '' for a class that sets nothing.
	 */
	public static function css( array $class ) {
		$name  = $class['name'];
		$sel   = '.' . $name;
		$style = $class['style'];
		$views = SNN_Style::view_widths();
		$css   = '';

		$merged = array();
		$above  = array();
		$before = array();
		$after  = array();
		foreach ( array_merge( array( 'base' => 0 ), $views ) as $level => $width ) {
			$own = is_array( $style[ $level ] ?? null ) ? $style[ $level ] : array();
			if ( 'base' !== $level && ! $own ) {
				continue;
			}
			$merged = array_merge( $merged, $own );
			$now    = self::last_values( self::declarations( $merged ) );
			$diff   = array();
			foreach ( $now as $prop => $value ) {
				if ( ! isset( $above[ $prop ] ) || $above[ $prop ] !== $value ) {
					$diff[] = $prop . ':' . $value;
				}
			}
			$body = $diff ? $sel . '{' . implode( ';', $diff ) . '}' : '';
			// The overlay (Apply to: Overlay) is the ::before; a view that drops it writes content:none.
			$overlay = SNN_Style_Props::overlay( $merged );
			if ( $overlay !== $before ) {
				$body .= $sel . '::before{' . ( $overlay ? implode( ';', $overlay ) : 'content:none' ) . '}';
			}
			$shapes = SNN_Style_Props::shapes( $merged );
			if ( $shapes !== $after ) {
				$body .= $sel . '::after{' . ( $shapes ? implode( ';', $shapes ) : 'content:none' ) . '}';
			}
			if ( '' !== $body ) {
				$css .= 'base' === $level ? $body : '@media (max-width:' . $width . 'px){' . $body . '}';
			}
			$above  = $now;
			$before = $overlay;
			$after  = $shapes;
		}

		// The states: the engine's state rules, on the class's values as a block's attributes.
		if ( ! empty( $style['states'] ) ) {
			$a = array_merge(
				$style['base'] ?? array(),
				array(
					'responsive' => array_intersect_key( $style, $views ),
					'states'     => $style['states'],
				)
			);
			$css .= str_replace( '.%CLASS%', $sel, SNN_Style::all_state_rules( $a, array() ) );
		}

		if ( ! empty( $style['css'] ) ) {
			$css .= SNN_Style::scope_css( $style['css'], $sel );
		}
		return $css;
	}

	/** The last value of each property in a list of declarations (a later one wins, as in the browser). */
	private static function last_values( array $decls ) {
		$out = array();
		foreach ( $decls as $decl ) {
			$pos = strpos( $decl, ':' );
			if ( false !== $pos ) {
				$out[ substr( $decl, 0, $pos ) ] = substr( $decl, $pos + 1 );
			}
		}
		return $out;
	}

	/**
	 * The class names of a block's ids, in the block's order, and their rules added to the page once. Unknown ids (a
	 * deleted class) are skipped.
	 *
	 * @return array array( names[], prefix ) The names for the element, and the style element to print before it when the
	 *               render is not a page (see SNN_Style_Sheet::add_class()).
	 */
	public static function use_classes( array $ids ) {
		$all    = self::by_id();
		$names  = array();
		$prefix = '';
		foreach ( self::clean_attribute( $ids ) as $id ) {
			if ( ! isset( $all[ $id ] ) ) {
				continue;
			}
			$names[] = $all[ $id ]['name'];
			$css     = self::css( $all[ $id ] );
			if ( '' !== $css ) {
				$prefix .= SNN_Style_Sheet::add_class( 'gc-' . $id, $css );
			}
		}
		return array( $names, $prefix );
	}

	/** Where a class is used: post id => title, for the manager's usage count. Reads the saved posts. */
	public static function usage() {
		global $wpdb;
		$out   = array();
		$rows  = $wpdb->get_results( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','private','future','pending') AND post_type NOT IN ('revision','attachment') AND post_content LIKE '%\"globalClasses\"%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $row ) {
			if ( preg_match_all( '/"globalClasses":\[([^\]]*)\]/', $row->post_content, $m ) ) {
				foreach ( $m[1] as $list ) {
					foreach ( json_decode( '[' . $list . ']', true ) ?: array() as $id ) {
						if ( is_string( $id ) ) {
							$out[ $id ][ (int) $row->ID ] = $row->post_title;
						}
					}
				}
			}
		}
		return $out;
	}
}

SNN_Global_Classes::init();

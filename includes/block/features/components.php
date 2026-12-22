<?php
/**
 * Components: reusable, custom-designed parts with limited, safe inputs for the client (in the style of Bricks), in place
 * of WordPress's role-based content-only mode.
 *
 *   Master     A private post of the type snn_component. Its content is ordinary SNN blocks. Its properties are kept in
 *              the meta _snn_component_props (JSON). Only users who can edit theme options (Admins) edit masters.
 *   Property   A named input: { id, label, group, desc, type: value|variant, bindings: [ { node, path } ], ... }.
 *              A binding points at one inner block (its snnNodeId attribute, stable when blocks move) and one attribute
 *              path of it: any attribute (content, text, every Style value), a view's value (responsive.tablet.gap), a
 *              state's value (states.hover.base.backgroundColor, states.hover.mobile.color) or a bundle:
 *              @image, @link, @padding, @margin, @radius (several attributes as one input) and @visible (shows or drops
 *              the block). One property may drive many bindings (1-to-many).
 *   Variant    A property with a fixed list of choices (Primary, Outline, Dark). A choice adds global classes to the bound
 *              blocks and may set values (sets: [ { node, path, value } ]). Its default choice applies when the
 *              instance picks none.
 *   Instance   The block snn/component on a page: { componentId, props: { id: value } }. A prop the instance does not set
 *              keeps the master's own value. Its inner blocks are snn/component-slot blocks, one per slot of the master.
 *   Slot       The block snn/component-slot { name, label, allowedBlocks }. In a master it marks an area the client may
 *              fill (its inner blocks are the default content). In an instance it holds that area's content.
 *
 * Rendering: the master's blocks are parsed, the instance's values are written onto them, and they are rendered as any
 * block is (SNN_Block_Render), with the instance's context: every value still goes through SNN_Blocks::clean(), so an
 * instance can never write what the block's own panel could not. A component inside itself renders nothing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Components {

	const POST_TYPE   = 'snn_component';
	const META_PROPS  = '_snn_component_props';
	const BLOCK       = 'snn/component';
	const SLOT        = 'snn/component-slot';
	const NODE_ATTR   = 'snnNodeId';
	/** User meta: a notice for the editor who moved a used master out of publish. */
	const NOTICE_META = 'snn_component_notice';
	const MAX_DEPTH   = 10;
	const MAX_PROPS   = 100;
	const MAX_BINDS   = 50;
	const MAX_OPTIONS = 20;

	/** The bundles: one input for several attributes. Keys of the value object => the attribute each writes. */
	const BUNDLES = array(
		'@image'   => array( 'imageId', 'imageUrl', 'imageDynamic', 'imageCustomUrl', 'altText', 'altDecorative' ),
		'@link'    => array( 'linkUrl', 'linkNewTab', 'linkRel', 'linkAriaLabel' ),
		'@padding' => array( 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft' ),
		'@margin'  => array( 'marginTop', 'marginRight', 'marginBottom', 'marginLeft' ),
		'@radius'  => array( 'borderTopLeftRadius', 'borderTopRightRadius', 'borderBottomRightRadius', 'borderBottomLeftRadius' ),
		'@visible' => array(),
	);

	/** The components being rendered, outermost first: [ id, slot fills, editor ]. Guards against a component in itself. */
	private static $stack = array();

	/** How often each component was rendered in this request: the second and later copies number their IDs (card-2). */
	private static $copies = array();
	/** Pages using each master, counted while the list shows them (for the trash confirmation). */
	private static $used = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 9 );
		add_action( 'init', array( __CLASS__, 'register_blocks' ), 20 );
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_caps' ), 10, 4 );
		// Reading a master (its blocks through the REST API) is for the users who may edit masters too.
		add_filter( 'map_meta_cap', array( __CLASS__, 'map_read' ), 10, 4 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'guard_rest' ), 10, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		// A master's blocks keep unique node IDs (a duplicated block copies its ID): checked when the master is saved.
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'unique_nodes' ), 20, 2 );
		// A master that leaves publish: its pages are purged, and its editor is told (notice). Saving or deleting it purges too.
		add_action( 'transition_post_status', array( __CLASS__, 'guard_status' ), 10, 3 );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'purge_on_save' ), 10, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'purge_on_delete' ), 10, 1 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_footer', array( __CLASS__, 'trash_guard_script' ) );
	}

	/* ------------------------------------------------------------------
	 * Registration
	 * ---------------------------------------------------------------- */

	/** The capability a user needs to edit masters, convert to and detach components. Admins by default. */
	public static function master_cap() {
		return (string) apply_filters( 'snn_component_master_cap', 'edit_theme_options' );
	}

	public static function can_edit_masters( $user_id = 0 ) {
		return $user_id ? user_can( $user_id, self::master_cap() ) : current_user_can( self::master_cap() );
	}

	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Components', 'snn' ),
					'singular_name' => __( 'Component', 'snn' ),
					'add_new_item'  => __( 'Add component', 'snn' ),
					'edit_item'     => __( 'Edit component', 'snn' ),
					'all_items'     => __( 'Components', 'snn' ),
					'search_items'  => __( 'Search components', 'snn' ),
					'not_found'     => __( 'No components yet.', 'snn' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_position'   => 59,
				'menu_icon'       => 'dashicons-screenoptions',
				'show_in_rest'    => true,
				'rest_base'       => 'snn-components',
				'hierarchical'    => false,
				'supports'        => array( 'title', 'editor', 'revisions', 'custom-fields' ),
				'capability_type' => array( 'snn_component', 'snn_components' ),
				'map_meta_cap'    => true,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
		register_post_meta(
			self::POST_TYPE,
			self::META_PROPS,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '[]',
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_props_json' ),
				'auth_callback'     => function ( $allowed, $key, $post_id ) {
					return current_user_can( 'edit_post', $post_id );
				},
			)
		);
	}

	/** The post type's own capabilities (edit_snn_components, ...) go to users with the master capability. */
	public static function grant_caps( $allcaps, $caps, $args, $user ) {
		$wanted = array_filter(
			(array) $caps,
			function ( $c ) {
				return is_string( $c ) && false !== strpos( $c, 'snn_component' );
			}
		);
		if ( ! $wanted ) {
			return $allcaps;
		}
		$need = self::master_cap();
		if ( false !== strpos( $need, 'snn_component' ) ) {
			return $allcaps;
		}
		if ( ! empty( $allcaps[ $need ] ) ) {
			foreach ( $wanted as $c ) {
				$allcaps[ $c ] = true;
			}
		}
		return $allcaps;
	}

	/** The core REST routes of masters (/wp/v2/snn-components) answer only users who may edit masters. */
	public static function guard_rest( $response, $handler, $request ) {
		if ( 0 === strpos( (string) $request->get_route(), '/wp/v2/snn-components' ) && ! self::can_edit_masters() ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'snn' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return $response;
	}

	public static function map_read( $caps, $cap, $user_id, $args ) {
		if ( 'read_post' === $cap && ! empty( $args[0] ) && self::POST_TYPE === get_post_type( (int) $args[0] ) ) {
			return array( self::master_cap() );
		}
		return $caps;
	}

	public static function register_blocks() {
		$context = array( SNN_Blocks::CONTEXT_POST, SNN_Blocks::CONTEXT_INDEX, SNN_Blocks::CONTEXT_COUNT, 'postId', 'postType' );
		register_block_type(
			self::BLOCK,
			array(
				'title'             => __( 'Component', 'snn' ),
				'category'          => 'design',
				'attributes'        => array(
					'componentId' => array( 'type' => 'number', 'default' => 0 ),
					'props'       => array( 'type' => 'object', 'default' => array() ),
					// The block's lasting ID (engine/ids.php), by which its translations are found. Not printed.
					'htmlId'      => array( 'type' => 'string', 'default' => '' ),
					// A nested instance inside a master is a binding target too (its props.<id> paths).
					self::NODE_ATTR => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback'   => array( __CLASS__, 'render_instance' ),
				'skip_inner_blocks' => true,
				'uses_context'      => $context,
				'supports'          => array( 'html' => false, 'className' => false, 'customClassName' => false, 'reusable' => false ),
			)
		);
		register_block_type(
			self::SLOT,
			array(
				'title'             => __( 'Component slot', 'snn' ),
				'category'          => 'design',
				'attributes'        => array(
					'name'          => array( 'type' => 'string', 'default' => 'content' ),
					'label'         => array( 'type' => 'string', 'default' => '' ),
					'allowedBlocks' => array( 'type' => 'array', 'default' => array() ),
					'htmlId'        => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback'   => array( __CLASS__, 'render_slot' ),
				'skip_inner_blocks' => true,
				'uses_context'      => $context,
				'supports'          => array( 'html' => false, 'className' => false, 'customClassName' => false, 'reusable' => false ),
			)
		);
	}

	/* ------------------------------------------------------------------
	 * Properties: cleaning
	 * ---------------------------------------------------------------- */

	/** The meta as stored: the cleaned properties as JSON. */
	public static function sanitize_props_json( $value ) {
		$list = is_string( $value ) ? json_decode( wp_unslash( $value ), true ) : $value;
		if ( is_string( $value ) && null === $list ) {
			$list = json_decode( $value, true );
		}
		return wp_json_encode( self::clean_props( is_array( $list ) ? $list : array() ) );
	}

	/** A property ID: p_ then lowercase letters, digits and underscores. */
	public static function clean_id( $id ) {
		$id = strtolower( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $id ) );
		return preg_match( '/^[a-z][a-z0-9_]{0,47}$/', $id ) ? $id : '';
	}

	/** A node ID: n_ then 4 to 16 lowercase letters or digits. */
	public static function clean_node( $node ) {
		return is_string( $node ) && preg_match( '/^n_[a-z0-9]{4,16}$/', $node ) ? $node : '';
	}

	/**
	 * A binding path, or '' when it is not one: an attribute name, a bundle, or an attribute inside responsive.<view>,
	 * states.<state>.<base|view|css>. Every part is a plain name. The value written there is cleaned again at render.
	 */
	public static function clean_path( $path ) {
		if ( ! is_string( $path ) || strlen( $path ) > 160 ) {
			return '';
		}
		$parts = explode( '.', $path );
		foreach ( $parts as $p ) {
			if ( ! preg_match( '/^@?[A-Za-z0-9_-]{1,64}$/', $p ) ) {
				return '';
			}
		}
		$last = end( $parts );
		if ( '@' === $last[0] && ! isset( self::BUNDLES[ $last ] ) ) {
			return '';
		}
		$n = count( $parts );
		if ( '@visible' === $last && 1 !== $n ) {
			return '';
		}
		if ( 'responsive' === $parts[0] ) {
			return 3 === $n ? $path : '';
		}
		if ( 'states' === $parts[0] ) {
			if ( 3 === $n && 'css' === $parts[2] ) {
				return $path;
			}
			return 4 === $n ? $path : '';
		}
		if ( 'props' === $parts[0] && 2 === $n ) {
			// A property of a nested instance: props.<innerPropId>. Bundles do not pass through.
			return '@' === $parts[1][0] ? '' : $path;
		}
		return 1 === $n ? $path : '';
	}

	/** A value for a binding: scalars and plain lists/objects of them, at most 4 levels and 20 kB of JSON. */
	public static function clean_value( $value, $depth = 0 ) {
		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return mb_substr( $value, 0, 20000 );
		}
		if ( is_array( $value ) && $depth < 4 ) {
			$out = array();
			foreach ( array_slice( $value, 0, 200, true ) as $k => $v ) {
				$key = is_int( $k ) ? $k : preg_replace( '/[^A-Za-z0-9_@:.-]/', '', (string) $k );
				if ( '' !== $key ) {
					$out[ $key ] = self::clean_value( $v, $depth + 1 );
				}
			}
			return strlen( (string) wp_json_encode( $out ) ) > 20000 ? array() : $out;
		}
		return null;
	}

	/** The bindings of a property: { node, path } pairs, unique, at most MAX_BINDS. */
	private static function clean_bindings( $list ) {
		$out  = array();
		$seen = array();
		foreach ( is_array( $list ) ? $list : array() as $b ) {
			$node = self::clean_node( $b['node'] ?? '' );
			$path = self::clean_path( $b['path'] ?? '' );
			if ( '' === $node || '' === $path || isset( $seen[ $node . '|' . $path ] ) ) {
				continue;
			}
			$seen[ $node . '|' . $path ] = true;
			$out[]                       = array( 'node' => $node, 'path' => $path );
			if ( count( $out ) >= self::MAX_BINDS ) {
				break;
			}
		}
		return $out;
	}

	/** The properties of a master, cleaned. Unknown keys are dropped; IDs are unique. */
	public static function clean_props( array $list ) {
		$out  = array();
		$ids  = array();
		foreach ( $list as $p ) {
			if ( ! is_array( $p ) ) {
				continue;
			}
			$id = self::clean_id( $p['id'] ?? '' );
			if ( '' === $id || isset( $ids[ $id ] ) ) {
				continue;
			}
			$ids[ $id ] = true;
			$type       = ( $p['type'] ?? 'value' ) === 'variant' ? 'variant' : 'value';
			$prop       = array(
				'id'       => $id,
				'label'    => mb_substr( sanitize_text_field( (string) ( $p['label'] ?? $id ) ), 0, 80 ),
				'group'    => mb_substr( sanitize_text_field( (string) ( $p['group'] ?? '' ) ), 0, 60 ),
				'desc'     => mb_substr( sanitize_text_field( (string) ( $p['desc'] ?? '' ) ), 0, 300 ),
				'type'     => $type,
				'bindings' => self::clean_bindings( $p['bindings'] ?? array() ),
			);
			if ( '' === $prop['label'] ) {
				$prop['label'] = $id;
			}
			if ( 'variant' === $type ) {
				$options = array();
				$values  = array();
				foreach ( array_slice( is_array( $p['options'] ?? null ) ? $p['options'] : array(), 0, self::MAX_OPTIONS ) as $o ) {
					$value = sanitize_key( (string) ( $o['value'] ?? '' ) );
					if ( '' === $value || isset( $values[ $value ] ) ) {
						continue;
					}
					$values[ $value ] = true;
					$sets             = array();
					foreach ( array_slice( is_array( $o['sets'] ?? null ) ? $o['sets'] : array(), 0, self::MAX_BINDS ) as $s ) {
						$node = self::clean_node( $s['node'] ?? '' );
						$path = self::clean_path( $s['path'] ?? '' );
							// A variant's choice sets attributes of its own nodes; it does not reach into nested instances.
							if ( '' !== $node && '' !== $path && 0 !== strpos( $path, 'props.' ) ) {
								$sets[] = array( 'node' => $node, 'path' => $path, 'value' => self::clean_value( $s['value'] ?? null ) );
							}
					}
					$options[] = array(
						'value'   => $value,
						'label'   => mb_substr( sanitize_text_field( (string) ( $o['label'] ?? $value ) ), 0, 80 ),
						'classes' => array_values( array_slice( array_filter( array_map( 'sanitize_key', is_array( $o['classes'] ?? null ) ? $o['classes'] : array() ) ), 0, 20 ) ),
						'sets'    => $sets,
					);
				}
				$prop['options'] = $options;
				$default         = sanitize_key( (string) ( $p['default'] ?? '' ) );
				$prop['default'] = isset( $values[ $default ] ) ? $default : ( $options ? $options[0]['value'] : '' );
			}
			$out[] = $prop;
			if ( count( $out ) >= self::MAX_PROPS ) {
				break;
			}
		}
		return $out;
	}

	/** The properties of a master, as stored. */
	public static function props( $id ) {
		$raw  = get_post_meta( (int) $id, self::META_PROPS, true );
		$list = is_string( $raw ) ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : array() );
		/** The properties before they are used: translation writes the texts of the variants here. */
		return (array) apply_filters( 'snn_component_props', self::clean_props( is_array( $list ) ? $list : array() ), (int) $id );
	}

	/** The props an instance sets, cleaned against the master's properties: unknown IDs and bad variant choices are dropped. */
	public static function clean_instance_props( $values, array $props ) {
		$out    = array();
		$values = is_array( $values ) ? $values : array();
		foreach ( $props as $p ) {
			if ( ! array_key_exists( $p['id'], $values ) || null === $values[ $p['id'] ] ) {
				continue;
			}
			$v = $values[ $p['id'] ];
			if ( 'variant' === $p['type'] ) {
				$v = sanitize_key( (string) $v );
				if ( ! in_array( $v, wp_list_pluck( $p['options'], 'value' ), true ) ) {
					continue;
				}
			} else {
				$v = self::clean_value( $v );
			}
			$out[ $p['id'] ] = $v;
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Masters
	 * ---------------------------------------------------------------- */

	/** The master post, when it may be rendered here: published, or any status for a user who can edit it. */
	public static function master( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		if ( 'publish' === $post->post_status || ( 'trash' !== $post->post_status && current_user_can( 'edit_post', $post->ID ) ) ) {
			return $post;
		}
		return null;
	}

	/** The slots of a master: name, label, allowed blocks and the default content (markup), in order. */
	public static function slots( $id ) {
		$post = get_post( (int) $id );
		$out  = array();
		if ( ! $post ) {
			return $out;
		}
		self::walk(
			parse_blocks( $post->post_content ),
			function ( $b ) use ( &$out ) {
				if ( self::SLOT === $b['blockName'] ) {
					$name = self::slot_name( $b['attrs']['name'] ?? '' );
					if ( ! isset( $out[ $name ] ) ) {
						$out[ $name ] = array(
							'name'          => $name,
							'label'         => sanitize_text_field( (string) ( $b['attrs']['label'] ?? '' ) ),
							'allowedBlocks' => self::clean_allowed( $b['attrs']['allowedBlocks'] ?? array() ),
							'content'       => serialize_blocks( $b['innerBlocks'] ),
						);
					}
					return false;
				}
				return true;
			}
		);
		return array_values( $out );
	}

	public static function slot_name( $name ) {
		$name = sanitize_key( (string) $name );
		return '' === $name ? 'content' : $name;
	}

	private static function clean_allowed( $list ) {
		return array_values( array_filter( is_array( $list ) ? $list : array(), function ( $n ) {
			return is_string( $n ) && preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $n );
		} ) );
	}

	/** Calls $fn on every parsed block, depth first. $fn returns false to skip a block's children. */
	public static function walk( array $blocks, callable $fn ) {
		foreach ( $blocks as $b ) {
			if ( empty( $b['blockName'] ) ) {
				continue;
			}
			if ( false !== $fn( $b ) && ! empty( $b['innerBlocks'] ) ) {
				self::walk( $b['innerBlocks'], $fn );
			}
		}
	}

	/** The master's raw value at a binding (for the instance's grey placeholder): null when none. */
	public static function master_value( array $blocks, $node, $path ) {
		$found = null;
		self::walk(
			$blocks,
			function ( $b ) use ( $node, $path, &$found ) {
				if ( null !== $found ) {
					return false;
				}
				if ( ( $b['attrs'][ self::NODE_ATTR ] ?? '' ) === $node ) {
					$found = self::read_path( (array) $b['attrs'], $path );
					if ( null === $found ) {
						$found = false;
					}
					return false;
				}
				return true;
			}
		);
		return false === $found ? null : $found;
	}

	/** Reads a path from attributes; a bundle gives an object of its keys that are set. */
	public static function read_path( array $attrs, $path ) {
		$parts = explode( '.', $path );
		$last  = array_pop( $parts );
		$cur   = $attrs;
		foreach ( $parts as $p ) {
			if ( ! is_array( $cur ) || ! array_key_exists( $p, $cur ) ) {
				return null;
			}
			$cur = $cur[ $p ];
		}
		if ( ! is_array( $cur ) ) {
			return null;
		}
		if ( '@visible' === $last ) {
			return true;
		}
		if ( isset( self::BUNDLES[ $last ] ) ) {
			$out = array();
			foreach ( self::BUNDLES[ $last ] as $k ) {
				if ( array_key_exists( $k, $cur ) ) {
					$out[ $k ] = $cur[ $k ];
				}
			}
			return $out ? $out : null;
		}
		return array_key_exists( $last, $cur ) ? $cur[ $last ] : null;
	}

	/** Writes a value at a path (a bundle writes each of its keys present in the value). Missing levels are made. */
	public static function write_path( array $attrs, $path, $value ) {
		$parts = explode( '.', $path );
		$last  = array_pop( $parts );
		$ref   = &$attrs;
		foreach ( $parts as $p ) {
			if ( ! isset( $ref[ $p ] ) || ! is_array( $ref[ $p ] ) ) {
				$ref[ $p ] = array();
			}
			$ref = &$ref[ $p ];
		}
		if ( isset( self::BUNDLES[ $last ] ) ) {
			if ( is_array( $value ) ) {
				foreach ( self::BUNDLES[ $last ] as $k ) {
					if ( array_key_exists( $k, $value ) ) {
						$ref[ $k ] = $value[ $k ];
					}
				}
			} elseif ( is_scalar( $value ) && in_array( $last, array( '@padding', '@margin', '@radius' ), true ) ) {
				// One value for every side.
				foreach ( self::BUNDLES[ $last ] as $k ) {
					$ref[ $k ] = (string) $value;
				}
			}
		} else {
			$ref[ $last ] = $value;
		}
		unset( $ref );
		return $attrs;
	}

	/**
	 * The changes an instance makes, by node: node => list of [ path, value ], plus the global classes to add (node => ids)
	 * and the hidden nodes. A variant's choice comes first, so a value the instance sets wins over the choice's.
	 */
	public static function overrides( array $props, array $values ) {
		$sets    = array();
		$classes = array();
		$hidden  = array();
		foreach ( $props as $p ) {
			if ( 'variant' !== $p['type'] ) {
				continue;
			}
			$choice = $values[ $p['id'] ] ?? $p['default'];
			foreach ( $p['options'] as $o ) {
				if ( $o['value'] !== $choice ) {
					continue;
				}
				foreach ( $p['bindings'] as $b ) {
					if ( $o['classes'] ) {
						$classes[ $b['node'] ] = array_merge( $classes[ $b['node'] ] ?? array(), $o['classes'] );
					}
				}
				foreach ( $o['sets'] as $s ) {
					$sets[ $s['node'] ][] = array( $s['path'], $s['value'] );
				}
			}
		}
		foreach ( $props as $p ) {
			if ( 'variant' === $p['type'] || ! array_key_exists( $p['id'], $values ) ) {
				continue;
			}
			foreach ( $p['bindings'] as $b ) {
				if ( '@visible' === $b['path'] ) {
					$on = $values[ $p['id'] ];
					if ( false === $on || 0 === $on || '0' === $on || 'false' === $on || '' === $on ) {
						$hidden[ $b['node'] ] = true;
					}
					continue;
				}
				$sets[ $b['node'] ][] = array( $b['path'], $values[ $p['id'] ] );
			}
		}
		return array( 'sets' => $sets, 'classes' => $classes, 'hidden' => $hidden );
	}

	/** The master's parsed blocks with an instance's changes written on them. Hidden blocks are dropped. */
	public static function apply( array $blocks, array $over, $id_suffix = '' ) {
		$out = array();
		foreach ( $blocks as $b ) {
			if ( empty( $b['blockName'] ) ) {
				$out[] = $b;
				continue;
			}
			$node = (string) ( $b['attrs'][ self::NODE_ATTR ] ?? '' );
			if ( '' !== $node && isset( $over['hidden'][ $node ] ) ) {
				continue;
			}
			$attrs = is_array( $b['attrs'] ) ? $b['attrs'] : array();
			if ( '' !== $node ) {
				foreach ( $over['sets'][ $node ] ?? array() as $set ) {
					$attrs = self::write_path( $attrs, $set[0], $set[1] );
				}
				if ( ! empty( $over['classes'][ $node ] ) ) {
					$attrs['globalClasses'] = array_values( array_unique( array_merge( (array) ( $attrs['globalClasses'] ?? array() ), $over['classes'][ $node ] ) ) );
				}
			}
			if ( '' !== $id_suffix && ! empty( $attrs['htmlId'] ) && is_string( $attrs['htmlId'] ) ) {
				$attrs['htmlId'] .= $id_suffix;
			}
			$b['attrs'] = $attrs;
			if ( ! empty( $b['innerBlocks'] ) ) {
				$b['innerBlocks'] = self::apply( $b['innerBlocks'], $over, $id_suffix );
				$b                = self::rebuild_inner( $b );
			}
			$out[] = $b;
		}
		return $out;
	}

	/** Keeps innerContent in step with innerBlocks after blocks were dropped (one null per inner block). */
	private static function rebuild_inner( array $b ) {
		$nulls = 0;
		foreach ( $b['innerContent'] as $c ) {
			if ( null === $c ) {
				++$nulls;
			}
		}
		$count = count( $b['innerBlocks'] );
		if ( $nulls === $count ) {
			return $b;
		}
		$content = array();
		$left    = $count;
		foreach ( $b['innerContent'] as $c ) {
			if ( null === $c ) {
				if ( $left > 0 ) {
					$content[] = null;
					--$left;
				}
			} else {
				$content[] = $c;
			}
		}
		while ( $left-- > 0 ) {
			$content[] = null;
		}
		$b['innerContent'] = $content;
		return $b;
	}

	/* ------------------------------------------------------------------
	 * Rendering
	 * ---------------------------------------------------------------- */

	/** True while the component is being rendered already (a component inside itself). */
	public static function in_stack( $id ) {
		foreach ( self::$stack as $frame ) {
			if ( $frame['id'] === (int) $id ) {
				return true;
			}
		}
		return false;
	}

	/** The render callback of snn/component. */
	public static function render_instance( $attributes, $content, $block ) {
		$id   = (int) ( $attributes['componentId'] ?? 0 );
		$ctx  = $block instanceof WP_Block && is_array( $block->context ) ? $block->context : array();
		$fill = array();
		if ( $block instanceof WP_Block ) {
			foreach ( $block->parsed_block['innerBlocks'] ?? array() as $inner ) {
				if ( self::SLOT === ( $inner['blockName'] ?? '' ) ) {
					$fill[ self::slot_name( $inner['attrs']['name'] ?? '' ) ] = $inner['innerBlocks'] ?? array();
				}
			}
		}
		return self::render_component( $id, (array) ( $attributes['props'] ?? array() ), $fill, $ctx, false );
	}

	/**
	 * A component, rendered: the master's blocks with the values written on them. $fill: slot name => parsed blocks (the
	 * instance's content). $editor: the slots of this component print an empty mount point for the editor (see components.js).
	 */
	public static function render_component( $id, array $values, array $fill, array $ctx, $editor = false ) {
		$id = (int) $id;
		if ( ! $id || count( self::$stack ) >= self::MAX_DEPTH || self::in_stack( $id ) ) {
			return '';
		}
		$post = self::master( $id );
		if ( ! $post ) {
			return '';
		}
		$props  = self::props( $id );
		$values = self::clean_instance_props( $values, $props );
		self::$copies[ $id ] = ( self::$copies[ $id ] ?? 0 ) + 1;
		$suffix = self::$copies[ $id ] > 1 ? '-' . self::$copies[ $id ] : '';
		/** The master's blocks before the instance's values: translation writes the master's texts here. */
		$master = (array) apply_filters( 'snn_component_blocks', parse_blocks( $post->post_content ), $id );
		$blocks = self::apply( $master, self::overrides( $props, $values ), $suffix );

		self::$stack[] = array( 'id' => $id, 'fill' => $fill, 'ctx' => $ctx, 'editor' => (bool) $editor );
		try {
			$html = '';
			foreach ( $blocks as $parsed ) {
				if ( empty( $parsed['blockName'] ) ) {
					$html .= trim( (string) ( $parsed['innerHTML'] ?? '' ) ) === '' ? '' : $parsed['innerHTML'];
					continue;
				}
				$html .= ( new WP_Block( $parsed, $ctx ) )->render();
			}
		} finally {
			array_pop( self::$stack );
		}
		return $html;
	}

	/** The render callback of snn/component-slot: the instance's content for it, or the master's default content. */
	public static function render_slot( $attributes, $content, $block ) {
		$name  = self::slot_name( $attributes['name'] ?? '' );
		$frame = end( self::$stack );
		$ctx   = $block instanceof WP_Block && is_array( $block->context ) ? $block->context : array();
		if ( ! $frame ) {
			// A slot outside a component (the master's own preview): its default content.
			return self::render_list( $block instanceof WP_Block ? ( $block->parsed_block['innerBlocks'] ?? array() ) : array(), $ctx );
		}
		if ( $frame['editor'] && 1 === count( self::$stack ) ) {
			// The editor draws the instance's slot content itself, in this place.
			return '<div class="snn-slot-mount" data-snn-slot="' . esc_attr( $name ) . '" style="display:contents"></div>';
		}
		if ( array_key_exists( $name, $frame['fill'] ) ) {
			// The fill belongs to the page around the component: rendered with this component's frame set aside, so a slot
			// inside the fill (a nested component's) reads the right fills.
			$saved = array_pop( self::$stack );
			try {
				return self::render_list( $frame['fill'][ $name ], $ctx );
			} finally {
				self::$stack[] = $saved;
			}
		}
		return self::render_list( $block instanceof WP_Block ? ( $block->parsed_block['innerBlocks'] ?? array() ) : array(), $ctx );
	}

	private static function render_list( array $blocks, array $ctx ) {
		$html = '';
		foreach ( $blocks as $parsed ) {
			if ( ! empty( $parsed['blockName'] ) ) {
				$html .= ( new WP_Block( $parsed, $ctx ) )->render();
			}
		}
		return $html;
	}

	/** Forgets the copies counted (tests render many pages in one run). */
	public static function reset_request() {
		self::$copies = array();
		self::$stack  = array();
	}

	/* ------------------------------------------------------------------
	 * Detach: the instance as plain blocks
	 * ---------------------------------------------------------------- */

	/** The master's blocks with the instance's values and slot content in place, as block markup. '' when not found. */
	public static function resolve_markup( $id, array $values, array $fill ) {
		$post = self::master( $id );
		if ( ! $post ) {
			return '';
		}
		$props  = self::props( $id );
		$values = self::clean_instance_props( $values, $props );
		$blocks = self::apply( parse_blocks( $post->post_content ), self::overrides( $props, $values ) );
		$blocks = self::replace_slots( $blocks, $fill );
		return serialize_blocks( self::strip_nodes( $blocks ) );
	}

	/** Slots replaced by their content (the fill, else the default), in place. */
	private static function replace_slots( array $blocks, array $fill ) {
		$out = array();
		foreach ( $blocks as $b ) {
			if ( self::SLOT === ( $b['blockName'] ?? '' ) ) {
				$name = self::slot_name( $b['attrs']['name'] ?? '' );
				foreach ( array_key_exists( $name, $fill ) ? $fill[ $name ] : ( $b['innerBlocks'] ?? array() ) as $inner ) {
					$out[] = $inner;
				}
				continue;
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$b['innerBlocks'] = self::replace_slots( $b['innerBlocks'], $fill );
				$b                = self::rebuild_inner( $b );
			}
			$out[] = $b;
		}
		return $out;
	}

	private static function strip_nodes( array $blocks ) {
		foreach ( $blocks as &$b ) {
			if ( isset( $b['attrs'][ self::NODE_ATTR ] ) ) {
				unset( $b['attrs'][ self::NODE_ATTR ] );
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$b['innerBlocks'] = self::strip_nodes( $b['innerBlocks'] );
			}
		}
		unset( $b );
		return $blocks;
	}

	/* ------------------------------------------------------------------
	 * Saving a master: unique node IDs
	 * ---------------------------------------------------------------- */

	/** A master's blocks: a node ID used twice (a duplicated block) is replaced on the later block. */
	public static function unique_nodes( $data, $postarr ) {
		if ( ( $data['post_type'] ?? '' ) !== self::POST_TYPE || false === strpos( (string) $data['post_content'], self::NODE_ATTR ) ) {
			return $data;
		}
		$content = wp_unslash( $data['post_content'] );
		$blocks  = parse_blocks( $content );
		$seen    = array();
		$changed = false;
		$blocks  = self::dedupe( $blocks, $seen, $changed );
		if ( $changed ) {
			$data['post_content'] = wp_slash( serialize_blocks( $blocks ) );
		}
		return $data;
	}

	private static function dedupe( array $blocks, array &$seen, &$changed ) {
		foreach ( $blocks as &$b ) {
			$node = $b['attrs'][ self::NODE_ATTR ] ?? '';
			if ( '' !== $node ) {
				if ( isset( $seen[ $node ] ) || '' === self::clean_node( $node ) ) {
					$b['attrs'][ self::NODE_ATTR ] = self::new_node();
					$changed                       = true;
				}
				$seen[ $b['attrs'][ self::NODE_ATTR ] ] = true;
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$b['innerBlocks'] = self::dedupe( $b['innerBlocks'], $seen, $changed );
			}
		}
		unset( $b );
		return $blocks;
	}

	public static function new_node() {
		return 'n_' . strtolower( wp_generate_password( 8, false, false ) );
	}

	/* ------------------------------------------------------------------
	 * Usage
	 * ---------------------------------------------------------------- */

	/** The posts that use a component (any status but trash and revisions). */
	public static function usage( $id ) {
		global $wpdb;
		$id   = (int) $id;
		$like = '%' . $wpdb->esc_like( '"componentId":' . $id ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_type NOT IN ('revision') AND post_status NOT IN ('trash','auto-draft')", $like ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			// Walk the parsed block tree: attribute order in the comment JSON is not guaranteed.
			if ( self::blocks_use( parse_blocks( $row->post_content ), $id ) ) {
				$out[] = (int) $row->ID;
			}
		}
		return $out;
	}

	/** True when any block in the tree is an instance of component $id. */
	private static function blocks_use( $blocks, $id, $depth = 0 ) {
		if ( $depth > 50 ) {
			return false;
		}
		foreach ( (array) $blocks as $b ) {
			if ( self::BLOCK === ( $b['blockName'] ?? '' ) && (int) ( $b['attrs']['componentId'] ?? 0 ) === $id ) {
				return true;
			}
			if ( ! empty( $b['innerBlocks'] ) && self::blocks_use( $b['innerBlocks'], $id, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------
	 * Leaving publish, purging the pages that show a master
	 * ---------------------------------------------------------------- */

	/** Every post that shows master $id: the pages that use it, and the masters that hold it (their pages too). */
	public static function affected( $id ) {
		$queue = array( (int) $id );
		$seen  = array();
		$out   = array();
		while ( $queue && count( $seen ) < 200 ) {
			$m = array_shift( $queue );
			if ( isset( $seen[ $m ] ) ) {
				continue;
			}
			$seen[ $m ] = true;
			foreach ( self::usage( $m ) as $user ) {
				$out[ $user ] = true;
				if ( self::POST_TYPE === get_post_type( $user ) ) {
					$queue[] = $user;
				}
			}
		}
		return array_keys( $out );
	}

	/**
	 * The pages that show master $id are purged from the caches that keep them: WordPress's own, the usual page-cache plugins'
	 * (when they are active) and the hook snn_component_pages_changed for anything else.
	 */
	public static function purge_pages( $id ) {
		$pages = self::affected( $id );
		foreach ( $pages as $page ) {
			clean_post_cache( $page );
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $page );
			}
			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( $page );
			}
			if ( function_exists( 'wp_cache_post_change' ) ) {
				wp_cache_post_change( $page );
			}
			do_action( 'litespeed_purge_single_post', $page );
		}
		do_action( 'snn_component_pages_changed', (int) $id, $pages );
		return $pages;
	}

	public static function purge_on_save( $post_id ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		self::purge_pages( $post_id );
	}

	public static function purge_on_delete( $post_id ) {
		if ( self::POST_TYPE === get_post_type( $post_id ) ) {
			self::purge_pages( $post_id );
		}
	}

	/** A master that leaves publish: its pages are purged, and the editor who did it is told when pages use it. */
	public static function guard_status( $new, $old, $post ) {
		if ( self::POST_TYPE !== $post->post_type || $new === $old ) {
			return;
		}
		self::purge_pages( $post->ID );
		$n   = count( self::usage( $post->ID ) );
		$uid = get_current_user_id();
		if ( 'publish' === $old && 'publish' !== $new && $n && $uid ) {
			update_user_meta( $uid, self::NOTICE_META, array( 'id' => (int) $post->ID, 'title' => get_the_title( $post ), 'count' => $n ) );
		}
	}

	/** The notice from guard_status, shown once on the next admin page. */
	public static function notice() {
		$uid  = get_current_user_id();
		$info = $uid ? get_user_meta( $uid, self::NOTICE_META, true ) : '';
		if ( ! is_array( $info ) || empty( $info['id'] ) ) {
			return;
		}
		delete_user_meta( $uid, self::NOTICE_META );
		$n = (int) $info['count'];
		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: component title, 2: number of pages */
					_n( '“%1$s” is no longer published. %2$d page uses it, and that page shows nothing from it until it is published again.', '“%1$s” is no longer published. %2$d pages use it, and those pages show nothing from it until it is published again.', $n, 'snn' ),
					(string) $info['title'],
					$n
				)
			)
		);
	}

	/**
	 * Asks before a used master is moved to the trash or deleted (the list's row and bulk actions, and the editor's Move to
	 * Trash). The counts come from the Used-on column, so no query runs here.
	 */
	public static function trash_guard_script() {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || ! in_array( $screen->base, array( 'edit', 'post' ), true ) ) {
			return;
		}
		if ( 'edit' === $screen->base ) {
			$counts = self::$used;
		} else {
			$id     = (int) get_the_ID();
			$counts = array( $id => count( self::usage( $id ) ) );
		}
		$text = __( 'Pages use this component (%d). Their instances show nothing from it once it is in the trash or deleted. Continue?', 'snn' );
		?>
		<script>
		(function () {
			var counts = <?php echo wp_json_encode( $counts ); ?>;
			var text = <?php echo wp_json_encode( $text ); ?>;
			function ok(ids) {
				var total = 0;
				ids.forEach(function (id) { total += counts[id] || 0; });
				return !total || window.confirm(text.replace('%d', total));
			}
			function rowId(el) {
				var tr = el.closest('tr');
				return tr && tr.id ? parseInt(tr.id.replace('post-', ''), 10) : 0;
			}
			document.addEventListener('click', function (e) {
				// The list's row action, the classic editor's link, or the block editor's Move to trash button.
				var a = e.target.closest ? e.target.closest('a.submitdelete, .editor-post-trash') : null;
				if (!a) return;
				var box = document.getElementById('post_ID');
				var onEditor = a.classList.contains('editor-post-trash') || !!a.closest('#delete-action');
				var id = onEditor && box ? parseInt(box.value, 10) : rowId(a);
				if (!ok([id])) {
					e.preventDefault();
					e.stopPropagation();
				}
			}, true);
			var form = document.getElementById('posts-filter');
			if (form) {
				form.addEventListener('submit', function (e) {
					var top = document.getElementById('bulk-action-selector-top');
					var bottom = document.getElementById('bulk-action-selector-bottom');
					var action = top && top.value !== '-1' ? top.value : (bottom ? bottom.value : '');
					if (action !== 'trash' && action !== 'delete') return;
					var ids = Array.prototype.map.call(form.querySelectorAll('input[name="post[]"]:checked'), function (c) { return parseInt(c.value, 10); });
					if (!ok(ids)) e.preventDefault();
				});
			}
		})();
		</script>
		<?php
	}

	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'title' === $k ) {
				$out['snn_props'] = __( 'Properties', 'snn' );
				$out['snn_uses']  = __( 'Used on', 'snn' );
			}
		}
		return $out;
	}

	public static function column( $col, $post_id ) {
		if ( 'snn_props' === $col ) {
			echo (int) count( self::props( $post_id ) );
		} elseif ( 'snn_uses' === $col ) {
			$n = count( self::usage( $post_id ) );
			self::$used[ (int) $post_id ] = $n;
			/* translators: %d: number of pages */
			echo esc_html( sprintf( _n( '%d page', '%d pages', $n, 'snn' ), $n ) );
		}
	}

	/* ------------------------------------------------------------------
	 * REST: the editor's list, preview and detach
	 * ---------------------------------------------------------------- */

	public static function routes() {
		register_rest_route(
			SNN_Dynamic_Data::REST_NS,
			'/components',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_list' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
		register_rest_route(
			SNN_Dynamic_Data::REST_NS,
			'/component/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_preview' ),
				'permission_callback' => function ( WP_REST_Request $r ) {
					$post_id = (int) $r['post_id'];
					return $post_id ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'componentId' => array( 'type' => 'integer', 'required' => true ),
					'props'       => array( 'type' => 'object', 'default' => array() ),
					'post_id'     => array( 'type' => 'integer', 'default' => 0 ),
				),
			)
		);
		register_rest_route(
			SNN_Dynamic_Data::REST_NS,
			'/component/resolve',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_resolve' ),
				'permission_callback' => function () {
					return self::can_edit_masters();
				},
				'args'                => array(
					'block' => array( 'type' => 'string', 'required' => true ),
				),
			)
		);
	}

	/**
	 * A master's properties, each binding described: the block it is on ('block'), whether it is still there ('missing'),
	 * and the master's value for the editor's grey placeholder ('master'). A binding into a nested instance (path
	 * props.<innerId>) also gets 'inner': the nested master's title and that property, described the same way, so the editor
	 * shows and edits it as that property. A nested property with no value of its own shows the nested master's value.
	 */
	public static function annotate( WP_Post $post, $depth = 0 ) {
		$blocks = parse_blocks( $post->post_content );
		$nodes  = array();
		self::walk(
			$blocks,
			function ( $b ) use ( &$nodes ) {
				$node = (string) ( $b['attrs'][ self::NODE_ATTR ] ?? '' );
				if ( '' !== $node ) {
					$nodes[ $node ] = array( 'name' => $b['blockName'], 'componentId' => (int) ( $b['attrs']['componentId'] ?? 0 ) );
				}
				return true;
			}
		);
		$props = self::props( $post->ID );
		foreach ( $props as $i => $p ) {
			foreach ( $p['bindings'] as $j => $b ) {
				$here = $nodes[ $b['node'] ] ?? null;
				$props[ $i ]['bindings'][ $j ]['block']   = $here ? $here['name'] : '';
				$props[ $i ]['bindings'][ $j ]['missing'] = null === $here;
				if ( $here && 0 === strpos( $b['path'], 'props.' ) ) {
					$inner = self::nested( $here['componentId'], substr( $b['path'], 6 ), $depth );
					if ( $inner ) {
						$props[ $i ]['bindings'][ $j ]['inner'] = $inner;
					}
					$props[ $i ]['bindings'][ $j ]['missing'] = null === $inner;
				}
			}
			$first                = $props[ $i ]['bindings'][0] ?? null;
			$props[ $i ]['master'] = $first && 'variant' !== $p['type'] ? self::master_value( $blocks, $first['node'], $first['path'] ) : null;
			if ( null === $props[ $i ]['master'] && $first && isset( $first['inner'] ) ) {
				$props[ $i ]['master'] = $first['inner']['prop']['master'] ?? null;
			}
		}
		return $props;
	}

	/** The property $prop_id of the master $cid, described as annotate() does; null when the master or property is missing. */
	private static function nested( $cid, $prop_id, $depth ) {
		$inner = $cid ? get_post( (int) $cid ) : null;
		if ( ! $inner || self::POST_TYPE !== $inner->post_type || $depth >= self::MAX_DEPTH ) {
			return null;
		}
		foreach ( self::annotate( $inner, $depth + 1 ) as $ip ) {
			if ( $ip['id'] === $prop_id ) {
				return array( 'componentId' => (int) $cid, 'title' => get_the_title( $inner ), 'prop' => $ip );
			}
		}
		return null;
	}

	/** One component as the editor reads it: its properties (with the block each binding is on and the master's value) and slots. */
	public static function describe( WP_Post $post ) {
		$props = self::annotate( $post );
		return array(
			'id'       => $post->ID,
			'title'    => get_the_title( $post ),
			'status'   => $post->post_status,
			'props'    => $props,
			'slots'    => self::slots( $post->ID ),
			'editLink' => self::can_edit_masters() ? admin_url( 'post.php?post=' . $post->ID . '&action=edit' ) : '',
		);
	}

	public static function rest_list() {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => self::can_edit_masters() ? array( 'publish', 'draft', 'private', 'pending', 'future' ) : array( 'publish' ),
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		return rest_ensure_response(
			array(
				'components'     => array_map( array( __CLASS__, 'describe' ), $posts ),
				'canEditMasters' => self::can_edit_masters(),
			)
		);
	}

	public static function rest_preview( WP_REST_Request $request ) {
		$id      = (int) $request['componentId'];
		$post_id = (int) $request['post_id'];
		$post    = $post_id ? get_post( $post_id ) : null;
		$values  = (array) $request['props'];
		$run     = function () use ( $id, $values, $post_id ) {
			$ctx = $post_id ? array( 'postId' => $post_id, 'postType' => get_post_type( $post_id ) ) : array();
			return self::render_component( $id, $values, array(), $ctx, true );
		};
		$exists = (bool) self::master( $id );
		$html   = $post ? (string) SNN_Dynamic_Data::with_post( $post, $run ) : (string) $run();
		return rest_ensure_response( array( 'html' => $html, 'found' => $exists ) );
	}

	public static function rest_resolve( WP_REST_Request $request ) {
		$parsed = parse_blocks( (string) $request['block'] );
		$parsed = $parsed[0] ?? null;
		if ( ! is_array( $parsed ) || self::BLOCK !== ( $parsed['blockName'] ?? '' ) ) {
			return new WP_Error( 'snn_not_component', __( 'Not a component block.', 'snn' ), array( 'status' => 400 ) );
		}
		$fill = array();
		foreach ( $parsed['innerBlocks'] as $inner ) {
			if ( self::SLOT === ( $inner['blockName'] ?? '' ) ) {
				$fill[ self::slot_name( $inner['attrs']['name'] ?? '' ) ] = $inner['innerBlocks'];
			}
		}
		$markup = self::resolve_markup( (int) ( $parsed['attrs']['componentId'] ?? 0 ), (array) ( $parsed['attrs']['props'] ?? array() ), $fill );
		if ( '' === $markup ) {
			return new WP_Error( 'snn_component_missing', __( 'The component was not found.', 'snn' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'markup' => $markup ) );
	}

	/** What the editor reads at load (snn.data.components). */
	public static function editor_data() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return array(
			'canEditMasters' => self::can_edit_masters(),
			'isMaster'       => $screen && self::POST_TYPE === $screen->post_type,
			'postType'       => self::POST_TYPE,
			'bundles'        => array_map( 'array_values', self::BUNDLES ),
			'newUrl'         => admin_url( 'post-new.php?post_type=' . self::POST_TYPE ),
			'listUrl'        => admin_url( 'edit.php?post_type=' . self::POST_TYPE ),
		);
	}
}

SNN_Components::init();

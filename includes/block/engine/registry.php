<?php
/**
 * The registry: finds the blocks, and registers each with WordPress.
 *
 * A block is a folder in blocks/ with a block.php that declares its class (see block.php in this folder for the
 * class, and blocks/_template for a folder to copy). Nothing else lists the blocks: the requires, the block types,
 * the editor scripts, the styles and the translations all come from what is found here. A folder whose name starts
 * with an underscore is not a block.
 *
 * The files of a block folder, by fixed name (each is used when it exists):
 *
 *   block.php    the class: definition, attributes, clean, element, render
 *   editor.js    the editor side: its Content tab (Pane) and its canvas (Canvas); never loaded for visitors
 *   style.css    the block's look, on the front end and on the editor's canvas
 *   front.js     front-end behaviour, loaded on pages where the block is printed
 *   editor.css   editor-only styling
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Blocks {

	/** The tags the HTML tag field offers when a block names none. */
	const TAGS = array( 'section', 'div', 'header', 'footer', 'main', 'article', 'aside', 'nav', 'ul', 'ol', 'li', 'figure', 'blockquote', 'address' );

	/** The context keys a query loop passes down: the post, its index and the total found. */
	const CONTEXT_POST  = 'snn/postId';
	const CONTEXT_INDEX = 'snn/queryIndex';
	const CONTEXT_COUNT = 'snn/queryCount';

	/** The block folder names => class names, once found (see load()). */
	private static $classes = array();

	/** The definitions, once read (see definitions()). Keyed by block name. */
	private static $definitions = null;

	public static function init() {
		self::load();
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
	}

	/** The blocks folder, with a trailing slash. */
	public static function dir() {
		return dirname( __DIR__ ) . '/blocks/';
	}

	/** The class of a folder: button is SNN_Button_Block, post-title is SNN_Post_Title_Block. */
	public static function class_name( $folder ) {
		return 'SNN_' . str_replace( ' ', '_', ucwords( str_replace( array( '-', '_' ), ' ', $folder ) ) ) . '_Block';
	}

	/** Loads every blocks/<folder>/block.php and keeps the folders whose class is a block. Only classes are declared here. */
	private static function load() {
		$files = glob( self::dir() . '*/block.php' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			$folder = basename( dirname( $file ) );
			if ( '_' === $folder[0] ) {
				continue;
			}
			require_once $file;
			$class = self::class_name( $folder );
			if ( class_exists( $class ) && is_subclass_of( $class, 'SNN_Block' ) ) {
				self::$classes[ $folder ] = $class;
			}
		}
	}

	/**
	 * The definitions, keyed by block name, in the order of their 'order' (then by name). Read once, at init or later:
	 * a definition has translated text.
	 */
	public static function definitions() {
		if ( null === self::$definitions ) {
			$all = array();
			foreach ( self::$classes as $folder => $class ) {
				$def = self::normalise( call_user_func( array( $class, 'definition' ) ), $folder, $class );
				if ( $def ) {
					// The block's own attributes, for the editor (read here, not through definition(), which needs this list).
					$def['attributes'] = (array) call_user_func( array( $class, 'attributes' ) );
					$all[ $def['name'] ] = $def;
				}
			}
			uasort(
				$all,
				function ( $x, $y ) {
					return array( $x['order'], $x['name'] ) <=> array( $y['order'], $y['name'] );
				}
			);
			self::$definitions = $all;
		}
		return self::$definitions;
	}

	/** A definition with every key set. Null when it has no name. */
	private static function normalise( $def, $folder, $class ) {
		if ( ! is_array( $def ) || empty( $def['name'] ) ) {
			return null;
		}
		$def += array(
			'title'         => $def['name'],
			'tag'           => 'div',
			'tags'          => self::TAGS,
			'icon'          => 'block-default',
			'category'      => 'design',
			'order'         => 100,
			'layout'        => array(),
			'supports'      => array(),
			// Nesting and context (see SNN_Block::definition()).
			'parent'        => array(),
			'ancestor'      => array(),
			'allowedBlocks' => null,
			'template'      => array(),
			'templateLock'  => false,
			'provides'      => array(),
			// What a new block starts with (see SNN_Block::definition()).
			'starter'         => array(),
			'starterChildren' => array(),
			'starterGlobal'   => array(),
			'context'       => array(),
		);
		/**
		 * The starter values of one block, for a child theme or plugin: add, change or return an empty array for none.
		 *
		 * @param array  $starter attribute => value.
		 * @param string $name    The block's name, such as snn/section.
		 */
		$def['starter']         = (array) apply_filters( 'snn/block_starter', (array) $def['starter'], $def['name'] );
		$def['starterChildren'] = array_values( array_filter( (array) $def['starterChildren'], 'is_string' ) );
		$def['starterGlobal']   = (array) $def['starterGlobal'];
		$def['parent']   = array_values( array_filter( (array) $def['parent'], 'is_string' ) );
		$def['ancestor'] = array_values( array_filter( (array) $def['ancestor'], 'is_string' ) );
		if ( null !== $def['allowedBlocks'] ) {
			$def['allowedBlocks'] = array_values( array_filter( (array) $def['allowedBlocks'], 'is_string' ) );
		}
		$def['template']     = is_array( $def['template'] ) ? array_values( $def['template'] ) : array();
		$def['templateLock'] = in_array( $def['templateLock'], array( 'all', 'insert', 'contentOnly' ), true ) ? $def['templateLock'] : false;
		$def['provides']     = array_filter( (array) $def['provides'], 'is_string' );
		$def['context']      = array_values( array_filter( (array) $def['context'], 'is_string' ) );
		$def['layout']  += array(
			'display'       => 'block',
			'flexDirection' => 'row',
			// The align of a flex box with nothing set. A grid does not take it: its items stretch, so cards are equally tall.
			'alignItems'    => '',
		);
		$def['supports'] += array(
			'children' => false,
			'loop'     => false,
			'link'     => false,
			'style'    => true,
			// The H button (the hover state of the Style values). Off for a block whose look is its own code.
			'hover'    => true,
		);
		// A block that can be a link offers the a tag as well.
		if ( $def['supports']['link'] && ! in_array( 'a', $def['tags'], true ) ) {
			$def['tags'][] = 'a';
		}
		$def['folder'] = $folder;
		$def['class']  = $class;
		return $def;
	}

	/** One block's definition. A name that is not a block gets the Div definition, as an unknown block always did. */
	public static function definition( $name ) {
		$all = self::definitions();
		return $all[ $name ] ?? $all['snn/div'];
	}

	/** The class of a block, by its name. */
	public static function class_of( $name ) {
		return self::definition( $name )['class'];
	}

	/** True when the block has that support (children, loop, link). */
	public static function supports( $name, $feature ) {
		return ! empty( self::definition( $name )['supports'][ $feature ] );
	}

	/** wp-block-snn-section for snn/section. The theme's block defaults are written against it. */
	public static function block_class( $name ) {
		return 'wp-block-' . str_replace( '/', '-', $name );
	}

	public static function register() {
		foreach ( self::definitions() as $name => $def ) {
			$nesting = array_filter(
				array(
					'parent'         => $def['parent'],
					'ancestor'       => $def['ancestor'],
					'allowed_blocks' => $def['allowedBlocks'],
				),
				function ( $v ) {
					return null !== $v && array() !== $v;
				}
			);
			register_block_type(
				$name,
				$nesting + array(
					'attributes'       => self::attributes( $name ),
					'render_callback'  => array( 'SNN_Block_Render', 'render' ),
					// The engine renders the inner blocks itself, once (SNN_Block_Render::children()). Without this WordPress
					// renders them first as well, for a $content our callback never uses: twice per level, so a block eight
					// levels deep was rendered 128 times.
					'skip_inner_blocks' => true,
					// A loop passes its post and index to the blocks inside it, down the tree. postId and postType are core's
					// (a template or the core query loop gives them). A block's own context names come after.
					'uses_context'     => array_values( array_unique( array_merge( array( self::CONTEXT_POST, self::CONTEXT_INDEX, self::CONTEXT_COUNT, 'postId', 'postType' ), $def['context'] ) ) ),
					'provides_context' => $def['provides'],
					// The core panels are off: our own inspector has these settings.
					'supports'        => array(
						'html'            => false,
						'anchor'          => false,
						'className'       => false,
						'customClassName' => false,
						'color'           => false,
						'spacing'         => false,
						'dimensions'      => false,
						'typography'      => false,
						'layout'          => false,
						'background'      => false,
						'border'          => false,
						'shadow'          => false,
						'position'        => false,
					),
				)
			);
		}
	}

	/* ------------------------------------------------------------------
	 * Attributes
	 * ---------------------------------------------------------------- */

	/** Constant shared attributes across all blocks (cached once per request for 100+ block scaling). */
	private static function base_shared_attributes() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = array(
			'tagName'          => array( 'type' => 'string', 'default' => 'div' ),
			'htmlId'           => array( 'type' => 'string', 'default' => '' ),
			'cssClasses'       => array( 'type' => 'string', 'default' => '' ),
			// The global classes of the block (features/global-classes.php): their ids, in order.
			'globalClasses'    => array( 'type' => 'array', 'default' => array() ),
			'display'          => array( 'type' => 'string', 'default' => 'block' ),
			'flexDirection'    => array( 'type' => 'string', 'default' => 'row' ),
			'flexWrap'         => array( 'type' => 'string', 'default' => 'nowrap' ),
			'justifyContent'   => array( 'type' => 'string', 'default' => '' ),
			'alignItems'       => array( 'type' => 'string', 'default' => '' ),
			'gap'              => array( 'type' => 'string', 'default' => '' ),
			'columnGap'        => array( 'type' => 'string', 'default' => '' ),
			'rowGap'           => array( 'type' => 'string', 'default' => '' ),
			'gridColumns'      => array( 'type' => 'string', 'default' => '' ),
			'gridRows'         => array( 'type' => 'string', 'default' => '' ),
			'gridAutoFlow'     => array( 'type' => 'string', 'default' => 'row' ),
			'gridDense'        => array( 'type' => 'boolean', 'default' => false ),
			'justifyItems'     => array( 'type' => 'string', 'default' => '' ),
			'alignContent'     => array( 'type' => 'string', 'default' => '' ),
			'alignSelf'        => array( 'type' => 'string', 'default' => '' ),
			'justifySelf'      => array( 'type' => 'string', 'default' => '' ),
			'flexGrow'         => array( 'type' => 'string', 'default' => '' ),
			'flexShrink'       => array( 'type' => 'string', 'default' => '' ),
			'flexBasis'        => array( 'type' => 'string', 'default' => '' ),
			'columnSpan'       => array( 'type' => 'string', 'default' => '' ),
			'rowSpan'          => array( 'type' => 'string', 'default' => '' ),
			'columnStart'      => array( 'type' => 'string', 'default' => '' ),
			'rowStart'         => array( 'type' => 'string', 'default' => '' ),
			'gridArea'         => array( 'type' => 'string', 'default' => '' ),
			'gridAreas'        => array( 'type' => 'string', 'default' => '' ),
			'gridAutoColumns'  => array( 'type' => 'string', 'default' => '' ),
			'gridAutoRows'     => array( 'type' => 'string', 'default' => '' ),
			'order'            => array( 'type' => 'string', 'default' => '' ),
			'backgroundColor'  => array( 'type' => 'string', 'default' => '' ),
			'paddingTop'       => array( 'type' => 'string', 'default' => '' ),
			'paddingBottom'    => array( 'type' => 'string', 'default' => '' ),
			'maxWidth'         => array( 'type' => 'string', 'default' => '' ),
			'opacity'          => array( 'type' => 'string', 'default' => '' ),
			'overflow'         => array( 'type' => 'string', 'default' => '' ),
			// The values a view sets for itself: responsive = array( 'tablet' => array( 'gap' => '16' ), 'mobile' => ... ).
			'responsive'       => array( 'type' => 'object', 'default' => array() ),
			// The element states (hover, focus, first and the rest of SNN_Style::STATES), one layer each:
			// states = array( 'hover' => array( 'base' => array( key => value ), 'tablet' => ..., 'mobile' => ..., 'css' => '' ) ).
			'states'           => array( 'type' => 'object', 'default' => array() ),
			'conditions'       => array( 'type' => 'array', 'default' => array() ),
			'interactions'     => array( 'type' => 'array', 'default' => array() ),
			// The GSAP timeline of the pane: tweens (start, duration, stagger, ease, from and to) and the Scroll Trigger.
			'gsapTweens'       => array( 'type' => 'array', 'default' => array() ),
			'gsapScroll'       => array( 'type' => 'object', 'default' => array() ),
			'customCss'        => array( 'type' => 'string', 'default' => '' ),
			// The custom CSS of the Tablet and Mobile views: printed in the view's media query (SNN_Style::block_css()).
			'customCssTablet'  => array( 'type' => 'string', 'default' => '' ),
			'customCssMobile'  => array( 'type' => 'string', 'default' => '' ),
			// The custom CSS of the breakpoints the site added, by breakpoint id.
			'customCssViews'   => array( 'type' => 'object', 'default' => array() ),
			// A video behind the block (a block with children, see features/background-video.php).
			'backgroundVideo'       => array( 'type' => 'string', 'default' => '' ),
			'backgroundVideoPoster' => array( 'type' => 'string', 'default' => '' ),
			'backgroundVideoMobile' => array( 'type' => 'string', 'default' => '' ),
			'customAttributes' => array( 'type' => 'array', 'default' => array() ),
			// Search engines and AI answers do not quote this block (data-nosnippet, for div and section only).
			'noSnippet'        => array( 'type' => 'boolean', 'default' => false ),
			// The block's stable ID inside a component master: what a component property binds to (features/components.php).
			'snnNodeId'        => array( 'type' => 'string', 'default' => '' ),
			// The engine version the attributes were written in; 1 (the default) means before versions. See migrations.php.
			SNN_Block_Migrations::KEY => array( 'type' => 'integer', 'default' => 1 ),
		);
		// Every block can be printed once per post: a stored query renders on any block, as it always has. The panel
		// offers the Query group only where supports.loop is set.
		$cache['query'] = array( 'type' => 'object', 'default' => SNN_Query_Loop::defaults() );
		return $cache;
	}

	/** The attributes every block has. The editor gets the same names and defaults (see SNN_Block_Editor_Assets). */
	private static function shared_attributes( array $def ) {
		$out                  = self::base_shared_attributes();
		$out['tagName']       = array( 'type' => 'string', 'default' => $def['tag'] );
		$out['display']       = array( 'type' => 'string', 'default' => $def['layout']['display'] );
		$out['flexDirection'] = array( 'type' => 'string', 'default' => $def['layout']['flexDirection'] );
		return $out;
	}

	/** Shared + Style attribute schema, sent once to the editor so definitions stay compact at 100+ blocks. */
	public static function shared_attribute_schema() {
		static $schema = null;
		if ( null === $schema ) {
			$schema = self::base_shared_attributes() + SNN_Style_Props::attributes();
		}
		return $schema;
	}

	/**
	 * The names a block's own attributes may not use: the shared ones and every Style value of the property table.
	 * A block that needs a style value (an icon size, an object fit) uses the table's key and lets the engine clean it.
	 */
	public static function reserved_keys( $name ) {
		static $keys = null;
		if ( null === $keys ) {
			$keys = array_keys( self::shared_attribute_schema() );
		}
		return $keys;
	}

	/** The block's own non-reserved attributes (without link attributes, which the editor merges from linkAttributes). */
	public static function own_attributes_only( $name ) {
		$def      = self::definition( $name );
		$own      = (array) call_user_func( array( $def['class'], 'attributes' ) );
		$reserved = array_intersect_key( $own, array_flip( self::reserved_keys( $name ) ) );
		if ( $reserved ) {
			_doing_it_wrong( esc_html( $def['class'] ) . '::attributes', esc_html( 'Reserved attribute names: ' . implode( ', ', array_keys( $reserved ) ) ), '' );
			$own = array_diff_key( $own, $reserved );
		}
		return $own;
	}

	/**
	 * The block's own attributes: its class's, and the link settings of a block that can be a link. A name that is
	 * reserved (see reserved_keys()) is left out, with a notice for the developer: the engine's attribute wins.
	 */
	public static function own_attributes( $name ) {
		$def = self::definition( $name );
		$own = self::own_attributes_only( $name );
		return $def['supports']['link'] ? $own + SNN_Block_Link::attributes() : $own;
	}

	/** The attributes of one block: the shared ones, the Style properties, then its own. */
	public static function attributes( $name ) {
		return self::shared_attributes( self::definition( $name ) ) + SNN_Style_Props::attributes() + self::own_attributes( $name );
	}

	/** The attributes, cleaned: right type, allowed values, defaults for anything missing. */
	public static function clean( $attributes, $name ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$block      = isset( self::definitions()[ $name ] ) ? $name : 'snn/div';
		$def        = self::definition( $block );
		$defaults   = self::attributes( $block );
		// An older block is brought to the current shape first, so nothing below reads an old key (migrations.php).
		$attributes = SNN_Block_Migrations::run( $attributes, $def['class'] );

		$out = array();
		foreach ( $defaults as $key => $spec ) {
			$out[ $key ] = $attributes[ $key ] ?? $spec['default'];
		}

		$out['tagName']        = in_array( $out['tagName'], $def['tags'], true ) ? $out['tagName'] : $def['tag'];
		$out['display']        = self::pick( $out['display'], SNN_Style::DISPLAYS, $def['layout']['display'] );
		$out['flexDirection']  = self::pick( $out['flexDirection'], SNN_Style::FLEX_DIRECTION, $def['layout']['flexDirection'] );
		$out['flexWrap']       = self::pick( $out['flexWrap'], SNN_Style::FLEX_WRAP, 'nowrap' );
		$out['justifyContent'] = self::pick( $out['justifyContent'], SNN_Style::JUSTIFY, '' );
		$out['alignItems']     = self::pick( $out['alignItems'], SNN_Style::ALIGN, '' );
		$out['gridAutoFlow']   = self::pick( $out['gridAutoFlow'], SNN_Style::GRID_FLOW, 'row' );
		$out['gridDense']      = true === $out['gridDense'] || 1 === $out['gridDense'] || 'true' === $out['gridDense'];
		$out['justifyItems']   = self::pick( $out['justifyItems'], SNN_Style::JUSTIFY_ITEMS, '' );
		$out['alignContent']   = self::pick( $out['alignContent'], SNN_Style::ALIGN_CONTENT, '' );
		$out['alignSelf']      = self::pick( $out['alignSelf'], SNN_Style::ALIGN_SELF, '' );
		$out['justifySelf']    = self::pick( $out['justifySelf'], SNN_Style::JUSTIFY_SELF, '' );
		// The text values: the table's (every layout and Style value, except the boolean grid dense) and the ID and classes.
		foreach ( array_merge( array( 'htmlId', 'cssClasses' ), SNN_Style_Props::keys() ) as $key ) {
			if ( 'gridDense' !== $key ) {
				$out[ $key ] = is_scalar( $out[ $key ] ) ? (string) $out[ $key ] : '';
			}
		}
		$out['gsapTweens']       = SNN_Animation::clean_tweens( $out['gsapTweens'] );
		$out['gsapScroll']       = SNN_Animation::clean_scroll( $out['gsapScroll'] );
		$out['customCss']        = SNN_Style::clean_css( $out['customCss'] );
		$out['customCssTablet']  = SNN_Style::clean_css( $out['customCssTablet'] );
		$out['customCssMobile']  = SNN_Style::clean_css( $out['customCssMobile'] );
		$out['customCssViews']   = array_filter( array_map( array( 'SNN_Style', 'clean_css' ), array_intersect_key( is_array( $out['customCssViews'] ) ? $out['customCssViews'] : array(), SNN_Style::view_widths() ) ) );
		foreach ( array( 'backgroundVideo', 'backgroundVideoPoster' ) as $key ) {
			$out[ $key ] = is_string( $out[ $key ] ) ? mb_substr( trim( $out[ $key ] ), 0, 2000 ) : '';
		}
		$out['backgroundVideoMobile'] = '0' === (string) ( is_scalar( $out['backgroundVideoMobile'] ) ? $out['backgroundVideoMobile'] : '' ) ? '0' : '';
		$out['customAttributes'] = self::clean_attributes( $out['customAttributes'] );
		$out['noSnippet']        = true === $out['noSnippet'];
		$out['snnNodeId']        = is_string( $out['snnNodeId'] ) && preg_match( '/^n_[a-z0-9]{4,16}$/', $out['snnNodeId'] ) ? $out['snnNodeId'] : '';
		$out['responsive']       = SNN_Style::clean_responsive( $out['responsive'] );
		$out['states']           = SNN_Style::clean_states( $out['states'] );
		$out['globalClasses']    = SNN_Global_Classes::clean_attribute( $out['globalClasses'] );
		$out['conditions']       = SNN_Block_Tools::sanitize_conditions( $out['conditions'] );
		$out['interactions']     = SNN_Block_Tools::sanitize_interactions( $out['interactions'] );
		$out['query'] = SNN_Query_Loop::sanitize( $out['query'] );
		$out[ SNN_Block_Migrations::KEY ] = SNN_Block_Migrations::VERSION;
		// The block's own settings, cleaned by its class. A reserved name from the class is ignored: the engine cleaned it above.
		$own = (array) call_user_func( array( $def['class'], 'clean' ), $attributes );
		$out = array_merge( $out, array_diff_key( $own, array_flip( self::reserved_keys( $block ) ) ) );
		if ( $def['supports']['link'] ) {
			$out = array_merge( $out, SNN_Block_Link::clean( $attributes ) );
		}
		return $out;
	}

	/**
	 * Custom attributes: up to 20 rows of name and value. A name is a plain name, or data- or aria-; an event
	 * handler (on...), class, id and style are left out, so the attributes cannot change the block's own look
	 * or run script.
	 */
	public static function clean_attributes( $value ) {
		$out  = array();
		$rows = is_array( $value ) ? array_slice( array_values( $value ), 0, 20 ) : array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['name'] ) || ! is_string( $row['name'] ) ) {
				continue;
			}
			$name = strtolower( trim( $row['name'] ) );
			if ( ! preg_match( '/^(data-|aria-)?[a-z][a-z0-9_-]{0,58}$/', $name ) || 0 === strpos( $name, 'on' ) || in_array( $name, array( 'class', 'id', 'style' ), true ) ) {
				continue;
			}
			$out[] = array(
				'name'  => $name,
				'value' => isset( $row['value'] ) && is_scalar( $row['value'] ) ? SNN_Block::plain_text( $row['value'], 300 ) : '',
			);
		}
		return $out;
	}

	private static function pick( $value, array $allowed, $default ) {
		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : $default;
	}

	/* ------------------------------------------------------------------
	 * The files of a block folder
	 * ---------------------------------------------------------------- */

	/** The path of one of a block's files from the theme folder (for a URL or a version), or '' when the folder has none. */
	public static function file( $folder, $file ) {
		static $cache = array();
		$key          = $folder . '/' . $file;
		if ( ! array_key_exists( $key, $cache ) ) {
			$path          = 'includes/block/blocks/' . $key;
			$cache[ $key ] = file_exists( SNN_PATH . $path ) ? $path : '';
		}
		return $cache[ $key ];
	}

	/** The handle of a block's style.css (snn-block-button) or front.js (snn-block-button-front). */
	public static function handle( $folder, $front = false ) {
		return 'snn-block-' . $folder . ( $front ? '-front' : '' );
	}

	/**
	 * Registers each block's style.css and front.js. They are enqueued strictly where the block is rendered
	 * (SNN_Block_Render::element()). Each stylesheet registers its disk path so WordPress inlines small rendered
	 * block CSS directly into <head> (0 extra HTTP requests), and front.js loads deferred in the footer.
	 */
	public static function register_assets() {
		foreach ( self::$classes as $folder => $class ) {
			$css = self::file( $folder, 'style.css' );
			if ( '' !== $css ) {
				$handle = self::handle( $folder );
				wp_register_style( $handle, SNN_URL . $css, array(), SNN_Block_Tools::version( $css ) );
				wp_style_add_data( $handle, 'path', SNN_PATH . $css );
			}
			$js = self::file( $folder, 'front.js' );
			if ( '' !== $js ) {
				wp_register_script(
					self::handle( $folder, true ),
					SNN_URL . $js,
					array(),
					SNN_Block_Tools::version( $js ),
					array(
						'in_footer' => true,
						'strategy'  => 'defer',
					)
				);
			}
		}
	}

	/**
	 * The URL of a block's style.css, or '' when it has none. The editor's canvas loads it for each block of that type
	 * when the block is drawn there (editor/canvas-styles.js), so the canvas never loads the style of a block it does not show.
	 */
	public static function style_url( $folder ) {
		$css = self::file( $folder, 'style.css' );
		return '' === $css ? '' : SNN_URL . $css . '?ver=' . SNN_Block_Tools::version( $css );
	}

	/** The block folders found, as folder => class. */
	public static function folders() {
		return self::$classes;
	}
}

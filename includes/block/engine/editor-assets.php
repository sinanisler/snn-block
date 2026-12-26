<?php
/**
 * The editor's scripts and styles for our blocks: the shared controls, the panel, and each block's editor.js and
 * editor.css. The block files are found by the registry, so a new block's files load without a change here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Block_Editor_Assets {

	/** The WordPress scripts the editor scripts use. Every script of ours gets them, so no block lists its own. */
	const WP_DEPS = array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-i18n', 'wp-rich-text', 'wp-api-fetch', 'wp-hooks', 'wp-plugins' );

	/** The handle of the joined editor script (see bundle()). */
	const BUNDLE = 'snn-editor';

	/** The handle of the joined editor stylesheet (see bundle_styles()). */
	const BUNDLE_CSS = 'snn-editor-css';

	/** The folder in the uploads folder where the joined editor assets are kept. */
	const CACHE_DIR = 'snn-block-cache';

	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
		// The animations' keyframes in the editor canvas (an iframe): enqueue_block_assets reaches it. Front pages load
		// them only when a block plays one (render.php).
		add_action(
			'enqueue_block_assets',
			function () {
				if ( is_admin() ) {
					self::enqueue_keyframes();
					// The canvas-only rules (loop badge, hidden and sticky blocks): see editor/canvas.css.
					$canvas = 'includes/block/editor/canvas.css';
					wp_enqueue_style( 'snn-canvas', SNN_URL . $canvas, array(), SNN_Block_Tools::version( $canvas ) );
				}
			}
		);
		add_filter( 'pre_load_script_translations', array( __CLASS__, 'bundle_translations' ), 10, 4 );
	}

	/** The keyframes of the Animation group's presets (front/keyframes.css). */
	public static function enqueue_keyframes() {
		$file = 'includes/block/front/keyframes.css';
		wp_enqueue_style( 'snn-keyframes', SNN_URL . $file, array(), SNN_Block_Tools::version( $file ) );
	}

	/**
	 * The shared scripts, in load order: handle => file. The blocks' editor.js files load after 'snn-link-fields' and
	 * before 'snn-layout-blocks', which registers the block types with what each editor.js handed in.
	 */
	private static function scripts() {
		$before = array(
			'snn-core'           => 'includes/block/editor/snn.js',
			'snn-migrations'     => 'includes/block/editor/migrations.js',
			'snn-canvas-styles'  => 'includes/block/editor/canvas-styles.js',
			'snn-tooltips'       => 'includes/block/controls/tooltips.js',
			'snn-var-order'      => 'includes/block/controls/var-order.js', // The V picker's order (also used by Global styles).
			'snn-color-picker'   => 'includes/block/controls/color-picker.js', // The one color popover (also used by Global styles).
			'snn-tag-options'    => 'includes/block/controls/tag-options.js', // The options of a tag, in the list of controls.js.
			'snn-controls'       => 'includes/block/controls/controls.js',
			'snn-layout-icons'   => 'includes/block/editor/layout-icons.js',
			'snn-style-props'    => 'includes/block/editor/style-props.js',
			'snn-block-tools'    => 'includes/block/controls/block-tools.js',
			'snn-animation-pane' => 'includes/block/controls/animation-pane.js',
			'snn-icon-picker'    => 'includes/block/controls/icon-picker.js',
			'snn-link-fields'    => 'includes/block/controls/link-fields.js',
			'snn-media'          => 'includes/block/controls/media.js',
			// The panel: shared, then the parts that use it in order (each uses the ones before it).
			'snn-panel-shared'        => 'includes/block/editor/panel/shared.js',
			'snn-panel-view'          => 'includes/block/editor/panel/view.js',
			'snn-panel-layout-fields' => 'includes/block/editor/panel/layout-fields.js',
			'snn-panel-query-fields'  => 'includes/block/editor/panel/query-fields.js',
			'snn-panel-css-editor'    => 'includes/block/editor/panel/css-editor.js',
			'snn-global-classes'      => 'includes/block/editor/global-classes.js',
			'snn-class-manager'       => 'includes/block/editor/class-manager.js',
			'snn-panel-style-pages'   => 'includes/block/editor/panel/style-pages.js',
			'snn-panel-panel'         => 'includes/block/editor/panel/panel.js',
			'snn-masonry-canvas'      => 'includes/block/front/masonry.js',
			'snn-view-toolbar'        => 'includes/block/editor/view-toolbar.js',
			'snn-css-drawer'          => 'includes/block/editor/css-drawer.js',
		);
		$blocks = array();
		foreach ( array_keys( SNN_Blocks::folders() ) as $folder ) {
			$file = SNN_Blocks::file( $folder, 'editor.js' );
			if ( '' !== $file ) {
				$blocks[ SNN_Blocks::handle( $folder ) . '-editor' ] = $file;
			}
		}
		$after = array(
			'snn-starters'              => 'includes/block/editor/starters.js',
			'snn-layout-blocks'         => 'includes/block/editor/register.js',
			'snn-block-clipboard'       => 'includes/block/editor/block-clipboard.js',
			'snn-featured-image-search' => 'includes/block/editor/featured-image-search.js',
			'snn-components'            => 'includes/block/editor/components.js',
		);
		return $before + $blocks + $after;
	}

	/** The editor stylesheets: handle => file. Each block's editor.css follows the shared ones. */
	private static function styles() {
		$out = array(
			'snn-color-picker'   => 'includes/block/controls/color-picker.css',
			'snn-controls'       => 'includes/block/controls/controls.css',
			'snn-animation-pane' => 'includes/block/controls/animation-pane.css',
			'snn-icon-picker'    => 'includes/block/controls/icon-picker.css',
			'snn-components'     => 'includes/block/editor/components.css',
		);
		foreach ( array_keys( SNN_Blocks::folders() ) as $folder ) {
			$file = SNN_Blocks::file( $folder, 'editor.css' );
			if ( '' !== $file ) {
				$out[ SNN_Blocks::handle( $folder ) . '-editor' ] = $file;
			}
		}
		return $out;
	}

	/** Every editor script file of the blocks, in load order (the translations builder reads this list too). */
	public static function script_files() {
		return array_values( self::scripts() );
	}

	/** Every editor stylesheet file of the blocks, in load order. */
	public static function style_files() {
		return array_values( self::styles() );
	}

	public static function enqueue() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		// The media library (wp.media) opens from an image field, such as the background image.
		wp_enqueue_media();
		// The CSS group of the Style tab is a code editor, as in the code snippets. False when the user has syntax
		// highlighting off: the group then shows a plain textarea.
		// lint on: WordPress then loads CSSLint; css-editor.js sets its own lint (it reads %root% as a class).
		$css_editor = wp_enqueue_code_editor( array( 'type' => 'text/css', 'codemirror' => array( 'lint' => true ) ) );

		$styles     = self::styles();
		$joined_css = self::bundle_styles( $styles );
		if ( $joined_css ) {
			// One request for every editor stylesheet (scales cleanly at 100+ blocks).
			wp_enqueue_style( self::BUNDLE_CSS, $joined_css['url'], array(), $joined_css['version'] );
		} else {
			$previous = '';
			foreach ( $styles as $handle => $file ) {
				wp_enqueue_style( $handle, SNN_URL . $file, $previous ? array( $previous ) : array(), SNN_Block_Tools::version( $file ) );
				$previous = $handle;
			}
		}

		$scripts = self::scripts();
		$deps    = self::WP_DEPS;
		if ( $css_editor ) {
			$deps[] = 'code-editor'; // wp.codeEditor, for the CSS group and the Code block.
		}
		$joined = self::bundle( $scripts );
		if ( $joined ) {
			// One request for every script: the joined file, with the translations of all of them (see bundle_translations()).
			wp_enqueue_script( self::BUNDLE, $joined['url'], $deps, $joined['version'], true );
			wp_set_script_translations( self::BUNDLE, 'snn', SNN_PATH . 'languages' );
			$first = self::BUNDLE;
		} else {
			// No file could be written: the scripts load one after another, each after the one before it.
			$first = 'snn-core';
			foreach ( $scripts as $handle => $file ) {
				wp_enqueue_script( $handle, SNN_URL . $file, $deps, SNN_Block_Tools::version( $file ), true );
				// Each handle has its own translations: languages/snn-<locale>-<handle>.json, made by languages/make-js-translations.php.
				wp_set_script_translations( $handle, 'snn', SNN_PATH . 'languages' );
				$deps = array( $handle );
			}
		}

		// What the scripts read, set before the first of them runs.
		wp_add_inline_script( $first, self::data_script( $css_editor ), 'before' );
	}

	/**
	 * The joined editor script: every script of scripts() in one file, in the same order. The file's name is a key of
	 * the versions of its parts, so a change to any script makes a new file (no build step). Older files are removed.
	 * Returns the URL and the version, or null when the file cannot be written.
	 */
	private static function bundle( array $scripts ) {
		$parts = array();
		foreach ( $scripts as $file ) {
			$parts[] = $file . '@' . SNN_Block_Tools::version( $file );
		}
		$key    = substr( md5( implode( '|', $parts ) ), 0, 12 );
		$name   = 'editor-' . $key . '.js';
		$upload = wp_upload_dir( null, false );
		if ( ! empty( $upload['error'] ) ) {
			return null;
		}
		$dir  = wp_normalize_path( trailingslashit( $upload['basedir'] ) . self::CACHE_DIR );
		$path = $dir . '/' . $name;
		if ( ! file_exists( $path ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return null;
			}
			$code = '';
			foreach ( $scripts as $file ) {
				$source = file_get_contents( SNN_PATH . $file );
				if ( false === $source ) {
					return null;
				}
				$code .= '/* ' . $file . " */\n" . $source . "\n;\n";
			}
			// Written under a temporary name and renamed, so a request never reads half of the file.
			$tmp = $path . '.' . wp_generate_password( 8, false ) . '.tmp';
			if ( false === file_put_contents( $tmp, $code ) || ! rename( $tmp, $path ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return null;
			}
			foreach ( (array) glob( $dir . '/editor-*.js' ) as $old ) {
				if ( wp_normalize_path( $old ) !== $path ) {
					unlink( $old );
				}
			}
		}
		return array(
			'url'     => trailingslashit( $upload['baseurl'] ) . self::CACHE_DIR . '/' . $name,
			'version' => $key,
		);
	}

	/**
	 * The joined editor stylesheet: every stylesheet of styles() in one cached file, in load order.
	 * Mirrors bundle() so 100+ blocks with editor.css still load in a single HTTP request.
	 */
	private static function bundle_styles( array $styles ) {
		$parts = array();
		foreach ( $styles as $file ) {
			$parts[] = $file . '@' . SNN_Block_Tools::version( $file );
		}
		$key    = substr( md5( implode( '|', $parts ) ), 0, 12 );
		$name   = 'editor-' . $key . '.css';
		$upload = wp_upload_dir( null, false );
		if ( ! empty( $upload['error'] ) ) {
			return null;
		}
		$dir  = wp_normalize_path( trailingslashit( $upload['basedir'] ) . self::CACHE_DIR );
		$path = $dir . '/' . $name;
		if ( ! file_exists( $path ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return null;
			}
			$css = '';
			foreach ( $styles as $file ) {
				$source = file_get_contents( SNN_PATH . $file );
				if ( false === $source ) {
					return null;
				}
				$source = self::prepare_bundled_css( $source, $file );
				$css   .= '/* ' . $file . " */\n" . $source . "\n";
			}
			$tmp = $path . '.' . wp_generate_password( 8, false ) . '.tmp';
			if ( false === file_put_contents( $tmp, $css ) || ! rename( $tmp, $path ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return null;
			}
			foreach ( (array) glob( $dir . '/editor-*.css' ) as $old ) {
				if ( wp_normalize_path( $old ) !== $path ) {
					unlink( $old );
				}
			}
		}
		return array(
			'url'     => trailingslashit( $upload['baseurl'] ) . self::CACHE_DIR . '/' . $name,
			'version' => $key,
		);
	}

	/**
	 * Strips UTF-8 BOM / @charset rules and rewrites relative url(...) references against the original theme file's
	 * directory so bundled CSS served from uploads/snn-block-cache/ resolves relative assets accurately.
	 */
	public static function prepare_bundled_css( $css, $file ) {
		$css  = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $css );
		$css  = preg_replace( '/@charset\s+[^;]+;/i', '', $css );
		$base = trailingslashit( SNN_URL . ltrim( dirname( $file ), '/' ) );
		return preg_replace_callback(
			'/url\(\s*(["\']?)(?!data:|https?:|\/\/|\/|#)([^"\')]+)\1\s*\)/i',
			function ( $m ) use ( $base ) {
				$quote = $m[1];
				$rel   = ltrim( preg_replace( '#^\./#', '', trim( $m[2] ) ), '/' );
				return 'url(' . $quote . $base . $rel . $quote . ')';
			},
			$css
		);
	}

	/**
	 * The translations of the joined script: the messages of each script's own file (languages/snn-<locale>-<handle>.json),
	 * merged and cached on disk per locale so 100+ blocks do not re-parse 100+ JSON files on every editor load.
	 */
	public static function bundle_translations( $json, $file, $handle, $domain ) {
		if ( self::BUNDLE !== $handle || null !== $json ) {
			return $json;
		}
		$locale = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) determine_locale() );
		$parts  = array_keys( self::scripts() );
		$files  = array();
		$sig    = array();
		foreach ( $parts as $part ) {
			$path = SNN_PATH . 'languages/' . $domain . '-' . $locale . '-' . $part . '.json';
			if ( is_readable( $path ) ) {
				$files[] = $path;
				$sig[]   = $part . '@' . (int) filemtime( $path );
			}
		}
		if ( ! $files ) {
			return null;
		}
		$key    = substr( md5( implode( '|', $sig ) ), 0, 12 );
		$upload = wp_upload_dir( null, false );
		$cached = '';
		if ( empty( $upload['error'] ) ) {
			$dir    = wp_normalize_path( trailingslashit( $upload['basedir'] ) . self::CACHE_DIR );
			$cached = $dir . '/editor-i18n-' . $domain . '-' . $locale . '-' . $key . '.json';
			if ( is_readable( $cached ) ) {
				$hit = file_get_contents( $cached );
				if ( false !== $hit && '' !== $hit ) {
					return $hit;
				}
			}
		}
		$messages = array();
		foreach ( $files as $path ) {
			$data = json_decode( (string) file_get_contents( $path ), true );
			if ( isset( $data['locale_data']['messages'] ) && is_array( $data['locale_data']['messages'] ) ) {
				// The union, not array_merge(): a numeric msgid must keep its key.
				$messages = $messages + $data['locale_data']['messages'];
			}
		}
		if ( ! $messages ) {
			return null;
		}
		$encoded = wp_json_encode(
			array(
				'domain'      => $domain,
				'locale_data' => array( 'messages' => $messages ),
			)
		);
		if ( '' !== $cached && is_string( $encoded ) && wp_mkdir_p( dirname( $cached ) ) ) {
			$tmp = $cached . '.' . wp_generate_password( 8, false ) . '.tmp';
			if ( false !== file_put_contents( $tmp, $encoded ) && rename( $tmp, $cached ) ) {
				foreach ( (array) glob( dirname( $cached ) . '/editor-i18n-' . $domain . '-' . $locale . '-*.json' ) as $old ) {
					if ( wp_normalize_path( $old ) !== $cached ) {
						@unlink( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}
				}
			} else {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		return $encoded;
	}

	/** The data of the editor scripts, as one script: each line sets one of the globals they read. */
	private static function data_script( $css_editor ) {
		$lists = 'includes/block/icons/icon-lists.json';
		// Each block's own data, from its class (editor_data()), keyed by its folder.
		$block_data = array();
		foreach ( SNN_Blocks::folders() as $folder => $class ) {
			$own = call_user_func( array( $class, 'editor_data' ) );
			if ( $own ) {
				$block_data[ $folder ] = $own;
			}
		}
		// The Global styles as this post sees them, its conditional styles included (style-sets.php).
		$global = SNN_Style_Sets::resolve( SNN_Global_Styles::get_values(), SNN_Style_Sets::for_post( (int) get_the_ID() ) );
		$data   = array(
			'controls'               => array(
				'dynamic'    => SNN_Dynamic_Data::for_editor(),
				'variables'  => self::variables(),
				'postTypes'  => SNN_Query_Loop::post_type_options(),
				'taxonomies' => SNN_Query_Loop::taxonomy_options(),
				'animations' => SNN_Animation::options(),
				'cssEditor'  => $css_editor,
				'orderBy'    => SNN_Query_Loop::order_by_options(),
				'tags'       => SNN_Blocks::TAGS,
			),
			'breakpoints'            => SNN_Style::view_widths(),
			'viewNames'              => SNN_Global_Styles::view_names(),
			// The element states the panel's state menu offers, id => selector (SNN_Style::STATES).
			'states'                 => SNN_Style::STATES,
			// The attribute shape version and its key (engine/migrations.php), for editor/migrations.js.
			'migrations'             => array( 'version' => SNN_Block_Migrations::VERSION, 'key' => SNN_Block_Migrations::KEY ),
			'animation'              => SNN_Animation::editor_data(),
			'blockTools'             => SNN_Block_Tools::editor_data(),
			'styleTable'             => SNN_Style_Props::for_editor(),
			'components'             => SNN_Components::editor_data(),
			'fontWeights'            => self::font_weights(),
			// What Global styles sets per block type: the starter values step aside for it (editor/starters.js).
			'globalBlocks'           => (object) $global['blocks'],
			'globalHeadings'         => (object) $global['typography']['headings'],
			'icon'                   => array( 'listsUrl' => add_query_arg( 'ver', SNN_Block_Tools::version( $lists ), SNN_URL . $lists ) ),
			'blocks'                 => (object) $block_data,
			// Shared + link attribute schemas sent once; editor/snn.js hydrates each definition's full attributes map
			// so window.snn.data stays compact at 100+ blocks instead of repeating ~160 attribute specs per block.
			'sharedAttributes'       => SNN_Blocks::shared_attribute_schema(),
			'linkAttributes'         => SNN_Block_Link::attributes(),
			// The block definitions, read by the editor script before it registers the blocks.
			'definitions'            => self::definitions(),
		);
		// One object on window.snn.data: the namespace the editor scripts read (editor/snn.js adds to it).
		return 'window.snn = window.snn || {}; window.snn.data = ' . wp_json_encode( $data, JSON_HEX_TAG ) . ';';
	}

	/** The definitions as the editor reads them: each carries only its own attributes (snn.js hydrates shared + link). */
	private static function definitions() {
		$out = array();
		foreach ( SNN_Blocks::definitions() as $name => $def ) {
			unset( $def['class'] );
			$def['attributes'] = (object) SNN_Blocks::own_attributes_only( $name );
			// The block's style.css, which the canvas loads when it draws the block (editor/canvas-styles.js).
			$def['styleUrl']   = SNN_Blocks::style_url( $def['folder'] );
			$out[]             = $def;
		}
		return $out;
	}

	/**
	 * The variables the V button offers, from Global Styles: colours and sizes, as plain variables (--black, --size-20).
	 * Each group has a kind, 'color' or 'size', so the picker can show the groups of the field's kind first (see controls.js).
	 */
	public static function variables( $v = null ) {
		$v      = is_array( $v ) ? $v : SNN_Global_Styles::get_values();
		$colors = array();
		foreach ( $v['colors'] as $c ) {
			$colors[] = array(
				'label' => $c['slug'],
				'value' => 'var(--' . $c['slug'] . ')',
				'color' => $c['color'], // a swatch in the picker
			);
			foreach ( SNN_Global_Styles::shades( $c ) as $step => $hex ) {
				$colors[] = array( 'label' => $c['slug'] . '-' . $step, 'value' => 'var(--' . $c['slug'] . '-' . $step . ')', 'color' => $hex, 'shade' => true );
			}
		}
		// Variables, one group per category (uncategorised last). Each item shows its value as a hint.
		$by_category = array();
		foreach ( $v['variables'] as $var ) {
			$by_category[ $var['category'] ][] = array(
				'label' => $var['name'],
				'value' => 'var(--' . $var['name'] . ')',
				'hint'  => $var['value'],
			);
		}
		$ordered = array();
		foreach ( array_merge( $v['categories'], array( '' ) ) as $category ) {
			if ( ! empty( $by_category[ $category ] ) ) {
				$ordered[ $category ] = $by_category[ $category ];
			}
		}
		$fonts = array( array( 'label' => 'system', 'value' => 'var(--font-system)' ) );
		foreach ( $v['fonts'] as $font ) {
			$fonts[] = array( 'label' => $font['name'], 'value' => 'var(--font-' . $font['slug'] . ')' );
		}
		$groups = array();
		if ( $colors ) {
			$groups[] = array(
				'key'   => 'color',
				'label' => __( 'Colors', 'snn' ),
				'kind'  => 'color',
				'items' => $colors,
			);
		}
		$i = 0;
		foreach ( $ordered as $category => $items ) {
			$groups[] = array(
				'key'   => 'var-' . $i++,
				'label' => '' === $category ? __( 'Variables', 'snn' ) : $category,
				'kind'  => 'size',
				'items' => $items,
			);
		}
		$groups[] = array(
			'key'   => 'font',
			'label' => __( 'Fonts', 'snn' ),
			'kind'  => 'font',
			'items' => $fonts,
		);
		return $groups;
	}

	/** The weights of each installed font, by slug (the Font weight choice lists only these). */
	public static function font_weights( $fonts = null ) {
		$out   = array();
		$fonts = is_array( $fonts ) ? $fonts : ( get_option( 'snn_global_styles', array() )['fonts'] ?? array() );
		foreach ( is_array( $fonts ) ? $fonts : array() as $font ) {
			$w = array();
			foreach ( (array) ( $font['faces'] ?? array() ) as $face ) {
				$w[] = (string) ( $face['weight'] ?? '' );
			}
			$out[ (string) ( $font['slug'] ?? '' ) ] = array_values( array_unique( array_filter( $w ) ) );
		}
		return (object) $out;
	}
}

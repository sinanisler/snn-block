<?php
/**
 * Clean slate: removes the WordPress core defaults that the block theme and the
 * block editor add on their own. Always on (not a feature toggle), because the
 * point is a predictable base for the SNN foundation blocks.
 *
 * Removed, block editor and front end:
 * - Core theme.json defaults: the default palette, gradients, duotone, font sizes,
 *   spacing sizes, shadow presets, aspect ratios, button and element colours, block
 *   settings and styles, and the spacing scale.
 * - Core block style variations (outline button, rounded image, plain quote, dots
 *   separator, and so on).
 * - The core block pattern directory and the remote pattern lookup.
 *
 * Removed, front end:
 * - The emoji detection script and emoji styles.
 * - Speculative loading (the prefetch script for same-site links).
 *
 * Kept on purpose: the CSS of each core block in use, the shared block-library CSS
 * (utility classes such as .screen-reader-text), core's skip link (accessibility;
 * core manages it), the font library's @font-face output, and the site's own global
 * styles (the wp_global_styles post, which holds the font library's fonts). Our own
 * global style system replaces the defaults later.
 *
 * Decisions and measurements: docs/research/clean-slate-2026-11-05.md
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Core theme.json defaults: the theme's base data starts empty, so no core palette,
// font sizes, spacing, shadows, duotone, aspect ratios, or element and block styles.
add_filter( 'wp_theme_json_data_default', 'snn_clean_slate_core_theme_json' );
function snn_clean_slate_core_theme_json( $theme_json ) {
	return new WP_Theme_JSON_Data( array( 'version' => 3, 'settings' => array(), 'styles' => array( 'elements' => array() ) ), 'default' );
}

// Core block style variations (the Styles panel in the inserter and the sidebar).
add_action( 'init', 'snn_clean_slate_core_block_styles', 100 );
function snn_clean_slate_core_block_styles() {
	foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $block_type ) {
		if ( 0 !== strpos( $name, 'core/' ) ) {
			continue;
		}
		foreach ( (array) $block_type->styles as $style ) {
			$style_name = is_array( $style ) ? ( $style['name'] ?? '' ) : (string) $style;
			if ( '' !== $style_name && WP_Block_Styles_Registry::get_instance()->is_registered( $name, $style_name ) ) {
				unregister_block_style( $name, $style_name );
			}
		}
		$block_type->styles = array();
	}
}

// Block editor: the editor's JavaScript store starts with legacy palette, gradient and
// font size lists (kept for backward compatibility). Send empty lists unless the server
// has already set them, so the store default cannot fill them back in.
add_filter( 'block_editor_settings_all', 'snn_clean_slate_editor_settings', 20 );
function snn_clean_slate_editor_settings( $settings ) {
	foreach ( array( 'colors', 'gradients', 'fontSizes' ) as $key ) {
		if ( ! isset( $settings[ $key ] ) ) {
			$settings[ $key ] = array();
		}
	}
	return $settings;
}

// Core block patterns, and the remote pattern directory that the inserter loads.
remove_theme_support( 'core-block-patterns' );
add_filter( 'should_load_remote_block_patterns', '__return_false' );

// Front end: emoji detection script and styles.
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
remove_action( 'wp_print_styles', 'print_emoji_styles' );

// Front end: speculative loading (the speculationrules prefetch script).
add_filter( 'wp_speculation_rules_configuration', '__return_null' );

/*
 * Full reset (Dec 2026): SNN global styles are the only source of design CSS.
 * Nothing from core's style system reaches the front end or the editor canvas:
 * - theme.json: the default, blocks, theme and user layers are all empty, so core's
 *   global stylesheet (layout rules, presets, element styles) has nothing to print, and
 *   Site Editor > Styles, the Font Library and any tool that writes the wp_global_styles
 *   post change nothing on the site.
 * - The global stylesheet, block-support styles, Additional CSS, the font library's
 *   @font-face output, block-library CSS and every core block's CSS are not loaded.
 * - In the editor canvas: core's global styles and the block-library CSS are removed.
 *   The editor's own interface CSS (components, block toolbar, placeholders) stays.
 * Our CSS: SNN_Global_Styles::site_css() (variables, fonts, base, block defaults).
 */

// Every theme.json layer is empty. (The default layer is emptied above.)
foreach ( array( 'wp_theme_json_data_blocks', 'wp_theme_json_data_theme', 'wp_theme_json_data_user' ) as $snn_layer_filter ) {
	add_filter( $snn_layer_filter, 'snn_clean_slate_empty_layer', 999 );
}
function snn_clean_slate_empty_layer( $theme_json ) {
	$origin = 'wp_theme_json_data_user' === current_filter() ? 'custom' : ( 'wp_theme_json_data_blocks' === current_filter() ? 'blocks' : 'theme' );
	// Empty settings and styles (not missing): core reads both keys without a check. A plain empty 'styles' is dropped
	// by the sanitizer, wp_get_global_styles() is then null, and WooCommerce stops with a fatal error on every page.
	// The empty 'elements' list survives and prints no CSS.
	$data = array( 'version' => 3, 'settings' => array(), 'styles' => array( 'elements' => array() ) );
	// The theme's names for its templates, header and footer are no styles: the Site Editor needs them.
	if ( 'theme' === $origin ) {
		$data += array_intersect_key( $theme_json->get_data(), array( 'customTemplates' => 1, 'templateParts' => 1 ) );
	}
	return new WP_Theme_JSON_Data( $data, $origin );
}

// Front end: core's global stylesheet, block-support styles, SVG filters, Additional CSS,
// the font library's @font-face, and the auto-sizes image fix.
add_action( 'after_setup_theme', 'snn_clean_slate_front_hooks', 99 );
function snn_clean_slate_front_hooks() {
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
	remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_stored_styles' );
	remove_action( 'wp_footer', 'wp_enqueue_stored_styles', 1 );
	remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
	remove_action( 'wp_head', 'wp_print_font_faces', 50 );
	remove_action( 'wp_head', 'wp_print_font_faces_from_style_variations', 50 );
	remove_action( 'wp_head', 'wp_print_auto_sizes_contain_css_fix', 1 );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_block_template_skip_link' );
	remove_action( 'wp_footer', 'the_block_template_skip_link' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_classic_theme_styles' );
	// Core's layout and elements supports add is-layout-* / wp-elements-* classes and generate
	// their own CSS on render. Our blocks have their own layout controls, so both are off.
	remove_filter( 'render_block', 'wp_render_layout_support_flag' );
	remove_filter( 'render_block', 'wp_render_elements_support' );
	remove_filter( 'pre_render_block', 'wp_render_elements_support_styles' );
}

/** A style handle that belongs to core's design CSS (not to the editor interface). */
function snn_clean_slate_is_core_style( $handle ) {
	return in_array( $handle, array( 'global-styles', 'core-block-supports', 'core-block-supports-duotone', 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'wp-img-auto-sizes-contain', 'wp-block-template-skip-link' ), true )
		|| 0 === strpos( $handle, 'wp-block-' );
}

/** Drop every queued core design style. Runs before the head and the footer print styles. */
function snn_clean_slate_dequeue_core_styles() {
	if ( is_admin() ) {
		return;
	}
	foreach ( (array) wp_styles()->queue as $handle ) {
		if ( snn_clean_slate_is_core_style( $handle ) ) {
			wp_dequeue_style( $handle );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'snn_clean_slate_dequeue_core_styles', 9999 );
add_action( 'wp_print_styles', 'snn_clean_slate_dequeue_core_styles', 0 );
add_action( 'wp_footer', 'snn_clean_slate_dequeue_core_styles', 19 );

// Core blocks load their CSS only when used, and never the full block-library file.
add_filter( 'should_load_separate_core_block_assets', '__return_true' );

// Block editor: no core global styles and no block-library CSS in the canvas, no layout
// styles, no Font Library, no custom colour or font-size UI from core.
add_filter( 'block_editor_settings_all', 'snn_clean_slate_editor_canvas', 999 );
function snn_clean_slate_editor_canvas( $settings ) {
	if ( isset( $settings['styles'] ) && is_array( $settings['styles'] ) ) {
		$settings['styles'] = array_values( array_filter( $settings['styles'], function ( $style ) {
			$type = $style['__unstableType'] ?? '';
			return empty( $style['isGlobalStyles'] ) && ! in_array( $type, array( 'core', 'user', 'presets' ), true );
		} ) );
	}
	if ( isset( $settings['__unstableResolvedAssets']['styles'] ) ) {
		$settings['__unstableResolvedAssets']['styles'] = preg_replace(
			'#<link[^>]+id=[\'"](wp-block-library(-theme)?|wp-block-[a-z0-9-]+|global-styles|classic-theme-styles|core-block-supports)-css[\'"][^>]*>\s*|<style[^>]+id=[\'"](wp-block-[a-z0-9-]+|global-styles|core-block-supports)-inline-css[\'"][^>]*>.*?</style>\s*#s',
			'',
			$settings['__unstableResolvedAssets']['styles']
		);
	}
	// Core's default editor styles (body 18px, p line-height 1.8) for themes without editor styles.
	$default_file = ABSPATH . WPINC . '/css/dist/block-editor/default-editor-styles.css';
	$default_css  = is_readable( $default_file ) ? trim( (string) file_get_contents( $default_file ) ) : '';
	if ( '' !== $default_css && isset( $settings['styles'] ) ) {
		$settings['styles'] = array_values( array_filter( $settings['styles'], function ( $style ) use ( $default_css ) {
			return trim( (string) ( $style['css'] ?? '' ) ) !== $default_css;
		} ) );
	}
	$settings['defaultEditorStyles'] = array();
	$settings['disableLayoutStyles'] = true;
	$settings['fontLibraryEnabled']  = false;
	$settings['colors']              = array();
	$settings['gradients']           = array();
	$settings['fontSizes']           = array();
	return $settings;
}

// The editor builds core's global styles again in the browser (base layout rules), after the
// server filter above. Remove them from the block editor settings whenever they come back.
add_action( 'enqueue_block_editor_assets', 'snn_clean_slate_editor_script' );
function snn_clean_slate_editor_script() {
	wp_register_script( 'snn-clean-slate', false, array( 'wp-data', 'wp-block-editor', 'wp-editor' ), null, true );
	wp_enqueue_script( 'snn-clean-slate' );
	wp_add_inline_script(
		'snn-clean-slate',
		'(function(d){var busy=false;'
		. 'function dirty(s){return (s||[]).some(function(x){return x.isGlobalStyles&&String(x.css||"").trim();});}'
		. 'function clean(s){return (s||[]).filter(function(x){return !x.isGlobalStyles;});}'
		. 'function strip(){if(busy)return;busy=true;try{'
		. 'var be=d.select("core/block-editor").getSettings().styles;if(dirty(be)){d.dispatch("core/block-editor").updateSettings({styles:clean(be)});}'
		. 'var ed=d.select("core/editor");if(ed&&ed.getEditorSettings){var es=ed.getEditorSettings().styles;if(dirty(es)){d.dispatch("core/editor").updateEditorSettings({styles:clean(es)});}}'
		. '}finally{busy=false;}}'
		. 'd.subscribe(strip);strip();})(wp.data);'
	);
}

// Site Editor: hide core Styles nav item, top-bar Styles button, Style Book, and block ?p=/styles.
add_action( 'admin_init', 'snn_clean_slate_redirect_site_editor_styles' );
function snn_clean_slate_redirect_site_editor_styles() {
	global $pagenow;
	if ( 'site-editor.php' !== ( $pagenow ?? '' ) ) {
		return;
	}
	$p = isset( $_GET['p'] ) ? wp_unslash( (string) $_GET['p'] ) : '';
	if ( '/styles' === $p || 0 === strpos( $p, '/styles/' ) || '/wp_global_styles' === $p ) {
		wp_safe_redirect( admin_url( 'site-editor.php' ) );
		exit;
	}
}

add_action( 'admin_head', 'snn_clean_slate_site_editor_styles_css' );
function snn_clean_slate_site_editor_styles_css() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'site-editor' !== $screen->id ) {
		return;
	}
	$label = esc_attr( __( 'Styles' ) );
	echo '<style id="snn-clean-slate-site-editor">'
		. '#global-styles-navigation-item,'
		. 'a[href*="p=%2Fstyles"],'
		. '.editor-header__settings button[aria-label="' . $label . '"]:not(.snn-gs-toolbar-button),'
		. '.edit-site-header-edit-mode__actions button[aria-label="' . $label . '"]:not(.snn-gs-toolbar-button),'
		. '.edit-site-global-styles-sidebar,'
		. '.editor-global-styles-sidebar'
		. '{display:none!important;}'
		. '</style>';
}

add_action( 'enqueue_block_editor_assets', 'snn_clean_slate_site_editor_styles_script' );
function snn_clean_slate_site_editor_styles_script() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'site-editor' !== $screen->id ) {
		return;
	}
	$label = esc_js( __( 'Styles' ) );
	wp_add_inline_script(
		'snn-clean-slate',
		'(function(d){'
		. 'function closeCoreStyles(){'
		. 'try{var iface=d.select("core/interface");if(iface&&iface.getActiveComplementaryArea&&"edit-site/global-styles"===iface.getActiveComplementaryArea("core")){d.dispatch("core/interface").disableComplementaryArea("core");}}catch(e){}'
		. 'document.querySelectorAll(".editor-header__settings button:not(.snn-gs-toolbar-button)").forEach(function(b){'
		. 'if(b.getAttribute("aria-label")==="' . $label . '"||(b.querySelector("svg path")&&String(b.querySelector("svg path").getAttribute("d")||"").indexOf("M12 4")===0)){b.style.display="none";}'
		. '});'
		. '}'
		. 'd.subscribe(closeCoreStyles);window.addEventListener("load",closeCoreStyles);closeCoreStyles();'
		. '})(wp.data);'
	);
}

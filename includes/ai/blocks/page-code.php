<?php
/**
 * Page-level custom code: CSS, JavaScript and script files for one post or page.
 *
 * What is stored per post (post meta, never in the content):
 *  - _snn_html_css   CSS that came with an HTML design (its <style> blocks and the
 *                    generated classes for inline styles). Replaced on each conversion.
 *  - _snn_page_css   CSS written on purpose (custom_css).
 *  - _snn_page_js    JavaScript (custom_js, plus inline scripts of a design).
 *  - _snn_page_scripts  https URLs of script files, loaded before _snn_page_js.
 *
 * Output: on the front end of that post only. CSS goes in the head after the theme
 * styles; scripts and JavaScript go in the footer, in that order. The same CSS also
 * goes into the block editor canvas (scoped by WordPress), so the editor shows the
 * design as the front end does. JavaScript does not run in the editor.
 *
 * Saving CSS, JavaScript or script files needs unfiltered_html (administrators have
 * it). Without it the content is passed through wp_kses_post and no code is kept.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Prepare content for storage from HTML or block markup.
 *
 * @param string $content    HTML design or block markup.
 * @param bool   $convert    Convert HTML to block markup (default true in the abilities).
 * @param bool   $allow_code Whether the user may store scripts (unfiltered_html).
 * @param string $mode       snn (our blocks, the default), core (one Custom HTML block per section with core text
 *                           blocks inside) or blocks (the older per-element core conversion).
 * @return array { markup, css, scripts: { src, inline }, fonts, report }
 */
function snn_blocks_prepare_content( $content, $convert, $allow_code, $mode = 'snn' ) {
    $content = (string) $content;
    $modes   = array(
        'snn'    => 'snn',
        'core'   => 'sections',
        'blocks' => 'blocks',
    );

    if ( $convert ) {
        $result = SNN_HTML_To_Blocks::convert( $content, array( 'allow_code' => $allow_code, 'mode' => $modes[ $mode ] ?? 'snn' ) );
    } else {
        $result = array(
            'markup'  => $content,
            'css'     => '',
            'scripts' => array( 'src' => array(), 'inline' => '' ),
            'fonts'   => array(),
            'report'  => array( 'blocks' => array(), 'html_fallbacks' => 0, 'dropped_attributes' => 0, 'warnings' => array() ),
        );
    }

    if ( ! $allow_code ) {
        $result['markup'] = wp_kses_post( $result['markup'] );
    }

    return $result;
}

/**
 * The report an ability returns after it stores content: the converter's report (when it converted) with the check
 * of the stored markup (snn_blocks_report): unknown and switched-off blocks, dropped values, Code blocks.
 */
function snn_blocks_content_report( array $prepared, $stored_markup ) {
    $check  = snn_blocks_report( $stored_markup );
    $report = (array) ( $prepared['report'] ?? array() );
    $out    = array(
        'mode'            => $report['mode'] ?? 'markup',
        'blocks'          => $check['blocks'],
        'code_fallbacks'  => $check['code_fallbacks'],
        'unknown_blocks'  => $check['unknown_blocks'],
        'disabled_blocks' => $check['disabled_blocks'],
        'dropped'         => array_merge(
            array_map( function ( $what ) {
                return array( 'value' => $what, 'reason' => 'not kept by the converter' );
            }, (array) ( $report['dropped'] ?? array() ) ),
            $check['dropped']
        ),
        'warnings'        => (array) ( $report['warnings'] ?? array() ),
    );
    foreach ( array( 'code_tags', 'unknown_tags', 'editable_text', 'html_fallbacks' ) as $key ) {
        if ( isset( $report[ $key ] ) ) {
            $out[ $key ] = $report[ $key ];
        }
    }
    if ( $stored_markup !== ( $prepared['markup'] ?? $stored_markup ) ) {
        $out['warnings'][] = 'The content was filtered when it was saved (your role cannot post unfiltered HTML): scripts, SVG and some attributes were removed.';
    }
    return $out;
}

/**
 * Store page code for a post. Keys that are not in $fields stay as they are;
 * an empty value removes the stored code.
 *
 * @param int   $post_id
 * @param array $fields  html_css (string), css (string), js (string), scripts (list of https URLs).
 */
function snn_page_code_save( $post_id, array $fields ) {
    $map = array(
        'html_css' => '_snn_html_css',
        'css'      => '_snn_page_css',
        'js'       => '_snn_page_js',
        'scripts'  => '_snn_page_scripts',
    );
    foreach ( $map as $key => $meta_key ) {
        if ( ! array_key_exists( $key, $fields ) ) {
            continue;
        }
        $value = $fields[ $key ];
        if ( '' === $value || array() === $value || null === $value ) {
            delete_post_meta( $post_id, $meta_key );
        } else {
            // WordPress expects slashed data here (it strips one level of slashes), so the code survives intact.
            update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
        }
    }
}

/**
 * Page code fields for snn_page_code_save(), from an ability's input.
 *
 * When content is given, the design's CSS and scripts replace the stored ones.
 * custom_css, custom_js and script_urls replace their stored values when given.
 *
 * @param array      $input    The ability input.
 * @param array|null $prepared Result of snn_blocks_prepare_content(), or null when no content was sent.
 */
function snn_ability_code_fields( array $input, $prepared = null ) {
    $fields = array();
    $js     = array();
    $src    = array();

    if ( null !== $prepared ) {
        $fields['html_css'] = (string) ( $prepared['css'] ?? '' );
        if ( ! empty( $prepared['scripts']['inline'] ) ) {
            $js[] = (string) $prepared['scripts']['inline'];
        }
        $src = array_merge( $src, (array) ( $prepared['scripts']['src'] ?? array() ) );
    }
    if ( array_key_exists( 'custom_css', $input ) ) {
        $fields['css'] = (string) $input['custom_css'];
    }
    if ( array_key_exists( 'custom_js', $input ) ) {
        $js[] = (string) $input['custom_js'];
    }
    if ( array_key_exists( 'script_urls', $input ) ) {
        $src = array_merge( $src, (array) $input['script_urls'] );
    }

    if ( null !== $prepared || array_key_exists( 'custom_js', $input ) ) {
        $fields['js'] = implode( "\n;\n", array_filter( array_map( 'trim', $js ) ) );
    }
    if ( null !== $prepared || array_key_exists( 'script_urls', $input ) ) {
        $fields['scripts'] = snn_page_code_clean_scripts( $src );
    }
    return $fields;
}

/** Whether a page template file exists in the active theme (or its parent). */
function snn_page_template_exists( $slug ) {
    $slug = sanitize_file_name( (string) $slug );
    if ( '' === $slug ) {
        return false;
    }
    return file_exists( get_stylesheet_directory() . '/templates/' . $slug . '.html' )
        || file_exists( get_template_directory() . '/templates/' . $slug . '.html' );
}

/** Validated list of script URLs: https only. */
function snn_page_code_clean_scripts( $urls ) {
    $out = array();
    foreach ( (array) $urls as $url ) {
        $url = esc_url_raw( trim( (string) $url ), array( 'https' ) );
        if ( '' !== $url ) {
            $out[] = $url;
        }
    }
    return array_values( array_unique( $out ) );
}

/** Code for a post, as it is printed on the front end. */
function snn_page_code_for_post( $post_id ) {
    $scripts = get_post_meta( $post_id, '_snn_page_scripts', true );
    return array(
        'css'     => trim( (string) get_post_meta( $post_id, '_snn_html_css', true ) . "\n" . (string) get_post_meta( $post_id, '_snn_page_css', true ) ),
        'js'      => trim( (string) get_post_meta( $post_id, '_snn_page_js', true ) ),
        'scripts' => is_array( $scripts ) ? $scripts : array(),
    );
}

/**
 * Layout reset for the snn-canvas template: removes the theme's spacing, width and
 * text wrapping from the content, so a design's own CSS decides the layout.
 * It is printed before the page's CSS, so the design's rules win on equal specificity.
 *
 * $imported: the page is an imported HTML design, which brings its own colours and sizes, so the Global styles step
 * back. A page built from blocks keeps the Global styles: they are its design.
 */
function snn_page_code_canvas_reset( $imported = true ) {
    $layout = '.wp-site-blocks,.wp-block-post-content{padding:0!important;margin:0!important;max-width:none!important;width:100%!important}'
        . '.wp-block-post-content>*{max-width:none;margin-inline:0;margin-block-start:0;margin-block-end:0}'
        . '.wp-block-group.is-layout-flow>*+*,.wp-block-group.is-layout-constrained>*+*,.wp-block-post-content>*+*{margin-block-start:0}'
        . '.wp-block-group,.wp-block-buttons,.wp-block-list,.wp-block-quote,.wp-block-details,.wp-block-table,.wp-block-image,.wp-block-code,.wp-block-paragraph,.wp-block-heading,.wp-block-separator{max-width:none;margin-block:0}';
    if ( ! $imported ) {
        return $layout;
    }
    return $layout
        // The theme's heading and link colours give way to the design: these rules weigh one tag (:where), so any class of
        // the design wins over them, and they come after the theme's own a:where(...) rule.
        . ':where(.wp-block-post-content) :is(h1,h2,h3,h4,h5,h6){color:inherit}'
        . ':where(.wp-block-post-content) a{color:inherit}'
        . '.wp-block-paragraph,.wp-block-heading,.wp-block-list-item{text-wrap:wrap}'
        // A design counts on the browser's own base size and line height (16px, normal); the theme's global styles
        // set others (html 15px, body line height 1.6), which would scale every rem and em of the design.
        . 'html{font-size:100%}body{font-size:1rem;line-height:normal}'
        . 'body{color:inherit;background:inherit}';
}

/** Whether the page holds an imported HTML design: it has CSS that came with one. */
function snn_page_code_is_import( $post_id ) {
    return '' !== trim( (string) get_post_meta( $post_id, '_snn_html_css', true ) );
}

add_action( 'wp_head', 'snn_page_code_print_head', 99 );
function snn_page_code_print_head() {
    if ( ! is_singular() ) {
        return;
    }
    $id   = get_queried_object_id();
    $code = snn_page_code_for_post( $id );
    $css  = $code['css'];
    if ( 'snn-canvas' === get_page_template_slug( $id ) ) {
        $css = snn_page_code_canvas_reset( snn_page_code_is_import( $id ) ) . "\n" . $css;
    }
    if ( '' === trim( $css ) ) {
        return;
    }
    // A stylesheet cannot be closed early from inside the CSS text.
    echo "<style id=\"snn-page-css\">\n" . str_ireplace( '</style', '<\/style', $css ) . "\n</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
}

/**
 * Editor-only layout reset for the snn-canvas template. The editor's root block list
 * is the content box, so it gets the same reset as the front end's content wrapper.
 */
function snn_page_code_editor_reset() {
    return '.is-root-container{max-width:none!important;width:100%!important;padding:0!important;margin:0!important}'
        // The top-level blocks lose the editor's own width and margins, but not the design's: no !important here.
        . '.is-root-container>*{max-width:none;margin-inline:0;margin-block:0}'
        // The theme's link and heading colors give way to the design in the editor too (the front end's rules name
        // .wp-block-post-content, which the canvas does not have).
        . ':where(.is-root-container) a,:where(.is-root-container) :is(h1,h2,h3,h4,h5,h6){color:inherit}'
        . snn_page_code_canvas_reset();
}

/**
 * The page CSS for the editor canvas, with the design's position kept. The editor gives every block element
 * position: relative with two classes (.block-editor-block-list__layout .block-editor-block-list__block), which beats a
 * design's .nav { position: fixed }. So each rule that sets position gets a twin after it, :is(its selectors) with
 * :not(#snn-editor) added, which weighs one ID more: it beats the editor's rule, and the design's own rules keep their
 * order among themselves. Selectors with a pseudo-element are left as they are (the editor rule does not reach them).
 */
function snn_page_code_editor_positions( $css ) {
    return preg_replace_callback(
        '/([^{}@;]+)\{([^{}]*)\}/',
        function ( $m ) {
            $selectors = trim( $m[1] );
            if ( ! preg_match_all( '/(?:^|;)\s*(position\s*:[^;]+)/i', $m[2], $found ) || false !== strpos( $selectors, '::' ) || preg_match( '/:(before|after|first-line|first-letter)\b|^(from|to|\d+%)/i', $selectors ) ) {
                return $m[0];
            }
            $last = trim( end( $found[1] ) );
            return $m[0] . ':is(' . $selectors . '):not(#snn-editor){' . $last . '}';
        },
        (string) $css
    );
}

/** Declarations of the html and body rules in a stylesheet, joined with ';'. */
function snn_page_code_root_declarations( $css ) {
    $found = array();
    if ( preg_match_all( '~(?:^|[\s;}])(?:html|body)\s*\{([^{}]*)\}~i', (string) $css, $matches ) ) {
        $found = $matches[1];
    }
    return trim( implode( ';', $found ), " \t\r\n;" );
}

/**
 * Page CSS in the block editor canvas. WordPress scopes these rules to the canvas
 * (body and :root rules map to the canvas wrapper), so the design's CSS is used
 * unchanged. Only posts that have page CSS get an entry.
 */
add_filter( 'block_editor_settings_all', 'snn_page_code_editor_styles', 10, 2 );
function snn_page_code_editor_styles( $settings, $context ) {
    $post = isset( $context->post ) ? $context->post : null;
    if ( ! $post instanceof WP_Post || ! is_array( $settings ) ) {
        return $settings;
    }
    $code = snn_page_code_for_post( $post->ID );
    if ( '' === trim( $code['css'] ) ) {
        return $settings;
    }
    $css = snn_page_code_editor_positions( $code['css'] );
    if ( 'snn-canvas' === get_page_template_slug( $post ) ) {
        $css = snn_page_code_editor_reset() . "\n" . $css;
    }
    // The canvas is a wrapper element, not the page's body, so the body's own
    // declarations (background, text colour, font) are copied onto it. The doubled
    // class beats the editor's global body styles.
    $root = snn_page_code_root_declarations( $code['css'] );
    if ( '' !== $root ) {
        $css = '.editor-styles-wrapper.editor-styles-wrapper{' . $root . "}\n" . $css;
    }
    // The canvas reset's base size and line height (see snn_page_code_canvas_reset) on the wrapper, which stands in
    // for the body; the design's own body declarations come after it and win.
    if ( 'snn-canvas' === get_page_template_slug( $post ) ) {
        $css = ".editor-styles-wrapper.editor-styles-wrapper{font-size:1rem;line-height:normal}\n" . $css;
    }
    // The design's body overflow would make the canvas wrapper a scroll container, which breaks sticky elements.
    $css .= "\n.editor-styles-wrapper{overflow:visible!important}";
    // Decorative overlays that scripts remove on the front end (converter class snn-decor) would cover the canvas.
    $css .= "\n.editor-styles-wrapper .snn-decor{display:none!important}";
    $settings['styles'][] = array(
        'css'            => $css,
        '__unstableType' => 'snn-page',
        'isGlobalStyles' => false,
    );
    return $settings;
}

add_action( 'wp_footer', 'snn_page_code_print_footer', 99 );
function snn_page_code_print_footer() {
    if ( ! is_singular() ) {
        return;
    }
    $code = snn_page_code_for_post( get_queried_object_id() );
    foreach ( snn_page_code_clean_scripts( $code['scripts'] ) as $src ) {
        echo '<script src="' . esc_url( $src ) . "\"></script>\n";
    }
    if ( '' !== $code['js'] ) {
        echo "<script id=\"snn-page-js\">\n" . str_ireplace( '</script', '<\/script', $code['js'] ) . "\n</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
    }
}

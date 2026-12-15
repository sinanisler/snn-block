<?php
/**
 * Font installing for the AI / MCP side, on top of the theme's global styles.
 *
 * The SNN Block theme switches core's style system off (includes/features/clean-slate.php): no theme.json, no
 * wp_global_styles post, no Font Library. A font lives in one place only, the snn_global_styles option, with its
 * files in WordPress's font directory (SNN_Global_Styles::install_font_files()). The functions below keep their old
 * names, because outside tools call them (the VPS "vps-html-to-blocks" mu-plugin: snn_font_install() and
 * snn_global_styles_upsert_font()), but they write the theme's own values now.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Install one font family (files in memory) into the global styles. An installed family gets the new faces added.
 *
 * @param string $family  Family name, for example Syne.
 * @param array  $faces   List of { bytes, weight, style, unicode_range, label|subset }.
 * @param bool   $palette Kept for old callers. Every installed font is in the font menus.
 * @return array|WP_Error { family, slug, variable, faces }
 */
function snn_font_install( $family, array $faces, $palette = true ) {
    foreach ( $faces as &$face ) {
        if ( ! isset( $face['subset'] ) && isset( $face['label'] ) ) {
            $face['subset'] = $face['label'];
        }
    }
    unset( $face );
    $values = SNN_Global_Styles::install_font_files( $family, $faces, true );
    return is_wp_error( $values ) ? $values : snn_font_result( $family, $values );
}

/** What an install returns: the family as it is saved now, with every face. */
function snn_font_result( $family, array $values ) {
    $slug = sanitize_title( trim( preg_replace( '/\s+/', ' ', (string) $family ) ) );
    foreach ( $values['fonts'] as $font ) {
        if ( $font['slug'] === $slug ) {
            return array(
                'family'   => $font['name'],
                'slug'     => $font['slug'],
                'variable' => 'var(--font-' . $font['slug'] . ')',
                'faces'    => array_map( function ( $f ) {
                    return array( 'weight' => $f['weight'], 'style' => $f['style'], 'format' => $f['format'], 'url' => $f['src'] );
                }, $font['faces'] ),
            );
        }
    }
    return new WP_Error( 'snn_font_invalid', 'The font was not saved.' );
}

/**
 * Old name, kept for outside tools: add faces whose files are stored already. Faces may come in the theme.json shape
 * (fontWeight, fontStyle, src list, unicodeRange) or in the theme's own (weight, style, src, unicode_range).
 *
 * @return array|WP_Error The saved global styles.
 */
function snn_global_styles_upsert_font( $family, $slug, $stack, array $faces ) {
    $list = array();
    foreach ( $faces as $face ) {
        $src    = $face['src'] ?? '';
        $src    = is_array( $src ) ? (string) reset( $src ) : (string) $src;
        $list[] = array(
            'weight'        => (string) ( $face['weight'] ?? $face['fontWeight'] ?? '400' ),
            'style'         => (string) ( $face['style'] ?? $face['fontStyle'] ?? 'normal' ),
            'subset'        => (string) ( $face['subset'] ?? '' ),
            'src'           => $src,
            'format'        => SNN_Global_Styles::format_from_src( $src ),
            'unicode_range' => (string) ( $face['unicode_range'] ?? $face['unicodeRange'] ?? '' ),
        );
    }
    return SNN_Global_Styles::add_font( $family, $list );
}

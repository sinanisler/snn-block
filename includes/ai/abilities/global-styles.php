<?php
/**
 * Global Styles Abilities
 * Registers snn/get-global-styles and snn/update-global-styles: the SNN global styles (the snn_global_styles
 * option: colours, variables, fonts, heading sizes, breakpoints, block defaults, editor switches) and the global
 * CSS (the snn_global_css option). The theme has no theme.json and core's style system is off, so these abilities
 * never touch the wp_global_styles post or the Additional CSS.
 */

add_action( 'wp_abilities_api_init', 'snn_register_global_styles_abilities' );
function snn_register_global_styles_abilities() {
    wp_register_ability(
        'snn/get-global-styles',
        array(
            'label'       => __( 'Get Global Styles', 'snn' ),
            'description' => __( 'Returns the SNN global styles: colors (each is the CSS variable --{slug}), variables (any CSS value, --{name}, in categories, optionally fluid), installed fonts (var(--font-{slug})), heading sizes, breakpoints, block defaults (blocks.{key}.{field} for Desktop, and blocks.{key}.responsive.{viewId}.{field} for Tablet/Mobile/custom breakpoints; values are color slugs, font slugs, weights, or lengths such as 24px or var(--size-30)), conditional styles (sets: each has a name, on, conditions and only the values it changes; they are laid over the default where a condition matches) and editor switches, plus the global CSS. Read it before changing anything with snn/update-global-styles, and send back the same shape.', 'snn' ),
            'category'    => 'content',
            'input_schema' => array(
                'type'       => 'object',
                'properties' => new stdClass(),
            ),
            'output_schema' => array(
                'type'       => 'object',
                'properties' => array(
                    'values'     => array( 'type' => 'object' ),
                    'global_css' => array( 'type' => 'string' ),
                    'fields'     => array( 'type' => 'object' ),
                    'limits'     => array( 'type' => 'object' ),
                ),
            ),
            'execute_callback' => function( $input ) {
                $values = SNN_Global_Styles::get_values();
                unset( $values['sizes'] ); // A read-only copy of the variables.
                // Which field of which block default takes which kind of value.
                $fields = array();
                foreach ( SNN_Block_Defaults::entries() as $key => $entry ) {
                    $fields[ $key ] = array();
                    foreach ( $entry['fields'] as $name ) {
                        $fields[ $key ][ $name ] = SNN_Block_Defaults::fields()[ $name ]['type'] ?? 'length';
                    }
                }
                return array(
                    'values'     => $values,
                    'global_css' => (string) get_option( SNN_Custom_CSS::OPTION, '' ),
                    'fields'     => $fields,
                    'limits'     => array(
                        'colors'    => SNN_Global_Styles::MAX_COLORS,
                        'variables' => SNN_Global_Styles::MAX_VARIABLES,
                        'fonts'     => SNN_Global_Styles::MAX_FONTS,
                    ),
                );
            },
            'permission_callback' => function() {
                return current_user_can( 'edit_theme_options' );
            },
            'meta' => array(
                'show_in_rest' => true,
                'readonly'     => true,
                'destructive'  => false,
                'idempotent'   => true,
            ),
        )
    );

    wp_register_ability(
        'snn/update-global-styles',
        array(
            'label'       => __( 'Update Global Styles', 'snn' ),
            'description' => __( 'Changes the SNN global styles. Send only what changes, in the shape snn/get-global-styles returns: objects merge key by key, lists replace as a whole (send the full colors or variables list). colors: [{"slug":"ink","color":"#06060a"}]. variables: [{"name":"space-m","value":"1.5rem","category":"Spacing"}] or fluid {"name":"text-xl","fluid":{"min":24,"max":40,"minVp":390,"maxVp":1440}}. typography: {"headings":{"h1":"3rem"}}. blocks: {"site":{"base_size":"16px"},"elements.link":{...}}. breakpoints: {"tablet":991,"mobile":478}. sets (the whole list of conditional styles): [{"name":"Shop","conditions":[{"type":"ids","values":["12"],"children":true,"exclude":false}],"blocks":{"site":{"color_background":"ink"}}}]. global_css replaces the site-wide CSS. remove_fonts takes font slugs and deletes their files. Fonts are added with snn/install-font. To change single colors or variables without the whole list: set_colors, remove_colors, set_variables, remove_variables. A value that is not valid is listed and nothing is saved.', 'snn' ),
            'category'    => 'content',
            'input_schema' => array(
                'type'       => 'object',
                'properties' => array(
                    'colors'       => array( 'type' => 'array', 'description' => 'The whole palette: [{slug, color (hex), dark (hex, optional: the color in dark mode), shades (true: adds --slug-50 to --slug-900)}]. Keep dark and shades of the colors you do not change.' ),
                    'set_colors'       => array( 'type' => 'array', 'description' => 'Add or change only these colors: [{slug, color, dark?, shades?}]. The others stay.' ),
                    'remove_colors'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Color slugs to remove.' ),
                    'set_variables'    => array( 'type' => 'array', 'description' => 'Add or change only these variables: [{name, value | fluid, category}]. The others stay.' ),
                    'remove_variables' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Variable names to remove.' ),
                    'dark_mode'    => array( 'type' => 'string', 'enum' => array( 'off', 'auto', 'button' ), 'description' => 'off, auto (follows the visitor\'s device) or button (only an element with the class snn-dark-toggle turns it on).' ),
                    'variables'    => array( 'type' => 'array', 'description' => 'The whole variables list: [{name, value, category, fluid?}].' ),
                    'categories'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Variable categories, in order.' ),
                    'typography'   => array( 'type' => 'object', 'description' => '{headings: {h1..h6: length}}' ),
                    'fluid'        => array( 'type' => 'object', 'description' => 'Fluid heading sizes, from phone to desktop: {"typography.headings.h1": {"min": 40, "max": 68, "minVp": 390, "maxVp": 1280}}. All four are numbers in px.' ),
                    'breakpoints'  => array( 'type' => 'object', 'description' => '{tablet, mobile, extra} in px. extra is the whole list of added breakpoints: [{id (bp- and 2 to 16 letters or digits), name, width}].' ),
                    'blocks'       => array( 'type' => 'object', 'description' => 'Block defaults: {key: {field: value, responsive?: {tablet?: {field: value}, mobile?: {...}, bp-*?: {...}}}}. Empty string = inherit.' ),
                    'sets'         => array( 'type' => 'array', 'description' => 'The whole list of conditional styles: [{id?, name, on, conditions: [{type, values, children, exclude}], blocks, typography, fluid}]. Types: any, front, blog, search, 404, ids (post IDs), singular (post types), terms and term_archive (taxonomy:term_id), archive (author, date, type:{post_type}, tax:{taxonomy}). Keep the id of a style you change.' ),
                    'editor'       => array( 'type' => 'object', 'description' => 'Editor switches: disable_core_blocks, enable_top_toolbar, disable_fullscreen.' ),
                    'global_css'   => array( 'type' => 'string', 'description' => 'Site-wide CSS. Replaces the current value.' ),
                    'remove_fonts' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Font slugs to uninstall (files are deleted).' ),
                ),
            ),
            'output_schema' => array(
                'type'       => 'object',
                'properties' => array(
                    'updated'       => array( 'type' => 'boolean' ),
                    'global_css'    => array( 'type' => 'boolean' ),
                    'removed_fonts' => array( 'type' => 'array' ),
                    'values'        => array( 'type' => 'object' ),
                ),
            ),
            'execute_callback' => function( $input ) {
                $input = is_array( $input ) ? $input : array();

                // The old theme.json shape does nothing on this theme: say so instead of saving nothing.
                $legacy = array_intersect( array_keys( $input ), array( 'settings', 'styles', 'custom_css' ) );
                if ( $legacy ) {
                    return new WP_Error( 'snn_theme_json_shape', sprintf( 'This theme has no theme.json; "%s" is not used. Send colors, variables, typography, blocks, breakpoints or global_css instead (see snn/get-global-styles).', implode( '", "', $legacy ) ) );
                }

                $keys    = array( 'colors', 'dark_mode', 'variables', 'categories', 'typography', 'fluid', 'breakpoints', 'blocks', 'sets', 'editor' );
                $partial = array_intersect_key( $input, array_flip( $keys ) );
                $errors  = snn_global_styles_lists( $input, $partial );
                $errors  = array_merge( $errors, snn_global_styles_fluid( $partial ) );
                $errors  = array_merge( $errors, snn_global_styles_errors( $input, $partial ) );
                if ( $errors ) {
                    return SNN_Native_Check::fail( $errors );
                }
                $values  = $partial ? SNN_Global_Styles::patch( $partial ) : null;

                $removed = array();
                foreach ( (array) ( $input['remove_fonts'] ?? array() ) as $slug ) {
                    $result = SNN_Global_Styles::remove_font( sanitize_title( (string) $slug ) );
                    if ( is_wp_error( $result ) ) {
                        return $result;
                    }
                    $removed[] = sanitize_title( (string) $slug );
                }

                $css_saved = false;
                if ( isset( $input['global_css'] ) ) {
                    update_option( SNN_Custom_CSS::OPTION, SNN_Custom_CSS::clean( (string) $input['global_css'] ) );
                    $css_saved = true;
                }

                $values = SNN_Global_Styles::get_values();
                unset( $values['sizes'] );
                return array(
                    'updated'       => (bool) $partial || (bool) $removed || $css_saved,
                    'global_css'    => $css_saved,
                    'removed_fonts' => $removed,
                    'values'        => $values,
                ) + snn_native_undo_version();
            },
            'permission_callback' => function() {
                return current_user_can( 'edit_theme_options' );
            },
            'meta' => array(
                'show_in_rest' => true,
                'readonly'     => false,
                'destructive'  => false,
                'idempotent'   => true,
            ),
        )
    );
}

/** set_colors, remove_colors, set_variables and remove_variables laid over the stored lists. Returns errors. */
function snn_global_styles_lists( array $input, array &$partial ) {
    $errors  = array();
    $current = SNN_Global_Styles::get_values();
    foreach ( array( 'colors' => 'slug', 'variables' => 'name' ) as $list => $id ) {
        $set    = $input[ 'set_' . $list ] ?? null;
        $remove = $input[ 'remove_' . $list ] ?? null;
        if ( null === $set && null === $remove ) {
            continue;
        }
        if ( isset( $partial[ $list ] ) ) {
            $errors[] = $list . ': send the whole list, or set_' . $list . ' and remove_' . $list . ', not both';
            continue;
        }
        $rows = array_column( $current[ $list ], null, $id );
        foreach ( (array) $set as $i => $row ) {
            $key = is_array( $row ) ? preg_replace( '/^--/', '', trim( (string) ( $row[ $id ] ?? '' ) ) ) : '';
            $key = 'colors' === $list ? sanitize_title( $key ) : $key;
            if ( '' === $key ) {
                $errors[] = 'set_' . $list . '[' . $i . ']: ' . $id . ' is missing';
                continue;
            }
            $old = $rows[ $key ] ?? array();
            if ( 'variables' === $list && isset( $row['value'] ) ) {
                unset( $old['fluid'] );
            }
            $rows[ $key ] = array( $id => $key ) + $row + $old;
        }
        foreach ( (array) $remove as $key ) {
            $key = preg_replace( '/^--/', '', trim( (string) $key ) );
            if ( ! isset( $rows[ $key ] ) ) {
                $errors[] = 'remove_' . $list . ': no "' . $key . '"';
            }
            unset( $rows[ $key ] );
        }
        $partial[ $list ] = array_values( $rows );
    }
    return $errors;
}

/** Fluid sizes are plain numbers in px. "40px" is taken as 40; anything else is an error instead of being dropped. */
function snn_global_styles_fluid( array &$partial ) {
    $errors = array();
    $read   = function ( $f, $path ) use ( &$errors ) {
        $f = is_array( $f ) ? $f : array();
        foreach ( array( 'min', 'max', 'minVp', 'maxVp' ) as $key ) {
            if ( is_string( $f[ $key ] ?? null ) && preg_match( '/^\s*(\d+(?:\.\d+)?)\s*(?:px)?\s*$/i', $f[ $key ], $m ) ) {
                $f[ $key ] = (float) $m[1];
            }
        }
        if ( null === SNN_Global_Styles::fluid_settings( $f ) ) {
            $errors[] = $path . ': needs min, max, minVp and maxVp as numbers in px, without rem or other units, for example {"min": 40, "max": 68, "minVp": 390, "maxVp": 1280}';
        }
        return $f;
    };
    foreach ( is_array( $partial['fluid'] ?? null ) ? $partial['fluid'] : array() as $path => $f ) {
        if ( ! preg_match( SNN_Global_Styles::FLUID_PATH_RE, (string) $path ) ) {
            $errors[] = 'fluid.' . $path . ': not a heading size. Use typography.headings.h1 to h6; a variable has its own fluid in set_variables';
            continue;
        }
        $partial['fluid'][ $path ] = $read( $f, 'fluid.' . $path );
    }
    foreach ( is_array( $partial['variables'] ?? null ) ? $partial['variables'] : array() as $i => $row ) {
        if ( is_array( $row ) && ! empty( $row['fluid'] ) ) {
            $partial['variables'][ $i ]['fluid'] = $read( $row['fluid'], 'variables "' . ( $row['name'] ?? $i ) . '".fluid' );
        }
    }
    return $errors;
}

/** What saving would drop or replace: every value sent that does not come back from the cleaning. */
function snn_global_styles_errors( array $input, array $partial ) {
    $errors  = array();
    $allowed = array( 'colors', 'set_colors', 'remove_colors', 'dark_mode', 'variables', 'set_variables', 'remove_variables', 'categories', 'typography', 'fluid', 'breakpoints', 'blocks', 'sets', 'editor', 'global_css', 'remove_fonts' );
    foreach ( array_diff( array_keys( $input ), $allowed ) as $key ) {
        $errors[] = $key . ': unknown' . SNN_Native_Check::nearest( $key, $allowed );
    }
    if ( ! $partial ) {
        return $errors;
    }
    $merged = SNN_Global_Styles::merge( SNN_Global_Styles::get_values(), $partial );
    foreach ( array_keys( (array) ( $partial['typography']['headings'] ?? array() ) ) as $tag ) {
        if ( ! isset( $partial['fluid'][ 'typography.headings.' . $tag ] ) ) {
            unset( $merged['fluid'][ 'typography.headings.' . $tag ] );
        }
    }
    $clean = SNN_Global_Styles::sanitize( $merged );
    foreach ( array( 'colors' => 'slug', 'variables' => 'name' ) as $list => $id ) {
        if ( ! isset( $partial[ $list ] ) ) {
            continue;
        }
        $kept = array_column( $clean[ $list ], null, $id );
        foreach ( $partial[ $list ] as $i => $row ) {
            $key = is_array( $row ) ? preg_replace( '/^--/', '', (string) ( $row[ $id ] ?? '' ) ) : '';
            $key = 'colors' === $list ? sanitize_title( $key ) : $key;
            if ( ! isset( $kept[ $key ] ) ) {
                $errors[] = $list . '[' . $i . '] "' . $key . '": ' . ( 'colors' === $list ? 'needs a slug and a hex color such as #b4532a' : 'needs a free name (not a color\'s) and a CSS value without ; { } < >' );
            } elseif ( 'colors' === $list && ! empty( $row['dark'] ) && empty( $kept[ $key ]['dark'] ) ) {
                $errors[] = $list . '[' . $i . '].dark: not a hex color';
            }
        }
    }
    // Values under blocks, headings and breakpoints: gone after cleaning means not valid.
    $gone = function ( $given, $kept, $path ) use ( &$gone, &$errors ) {
        if ( is_array( $given ) ) {
            foreach ( $given as $key => $value ) {
                $gone( $value, is_array( $kept ) ? ( $kept[ $key ] ?? null ) : null, $path . '.' . $key );
            }
            return;
        }
        if ( null === $given || '' === $given || false === $given ) {
            return;
        }
        if ( null === $kept || '' === $kept ) {
            $errors[] = $path . ': "' . mb_substr( is_scalar( $given ) ? (string) $given : '', 0, 60 ) . '" is not valid here (see fields in snn/get-global-styles)';
        }
    };
    foreach ( array( 'blocks', 'breakpoints' ) as $part ) {
        if ( isset( $partial[ $part ] ) ) {
            $gone( array_diff_key( (array) $partial[ $part ], array( 'extra' => 1 ) ), $clean[ $part ], $part );
        }
    }
    foreach ( (array) ( $partial['typography']['headings'] ?? array() ) as $tag => $size ) {
        $fluid = isset( $partial['fluid'][ 'typography.headings.' . $tag ] );
        if ( ! $fluid && ( ! isset( $clean['typography']['headings'][ $tag ] ) || ( $clean['typography']['headings'][ $tag ] !== $size && $clean['typography']['headings'][ $tag ] === SNN_Global_Styles::defaults()['typography']['headings'][ $tag ] ) ) ) {
            $errors[] = 'typography.headings.' . $tag . ': "' . ( is_scalar( $size ) ? $size : '' ) . '" is not a length';
        }
    }
    if ( isset( $partial['sets'] ) && count( $clean['sets'] ) !== count( (array) $partial['sets'] ) ) {
        $errors[] = 'sets: ' . ( count( (array) $partial['sets'] ) - count( $clean['sets'] ) ) . ' of ' . count( (array) $partial['sets'] ) . ' conditional styles are not valid';
    }
    return $errors;
}

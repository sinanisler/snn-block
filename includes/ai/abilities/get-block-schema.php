<?php
/**
 * Get Block Schema Ability
 * Registers snn/get-block-schema: the blocks in short, one block in full, or one topic (includes/ai/native/guide.php).
 * Read-only.
 */

add_action( 'wp_abilities_api_init', 'snn_register_get_block_schema_ability' );
function snn_register_get_block_schema_ability() {
    wp_register_ability(
        'snn/get-block-schema',
        array(
            'label'       => __( 'Get Block Schema', 'snn' ),
            'description' => __( 'The blocks of this site and how to write them. Without input: the list of blocks and topics. block: one block with its own settings. topic: styles, responsive, states, loop, conditions, interactions, animations, dynamic, icons or templates, each with an example; search narrows styles, dynamic and icons.', 'snn' ),
            'category'    => 'content',
            'input_schema' => array(
                'type'       => 'object',
                'properties' => array(
                    'block' => array(
                        'type'        => 'string',
                        'description' => 'One block, for example button.',
                    ),
                    'topic'  => array( 'type' => 'string', 'enum' => array_keys( snn_native_topics() ) ),
                    'search' => array( 'type' => 'string', 'description' => 'With topic styles, dynamic or icons, for example shadow or arrow.' ),
                ),
            ),
            'output_schema' => array( 'type' => 'object' ),
            'execute_callback' => function( $input ) {
                $input = is_array( $input ) ? $input : array();
                if ( ! empty( $input['block'] ) ) {
                    $name = SNN_Native_Tree::full_name( $input['block'] );
                    $defs = SNN_Blocks::definitions();
                    if ( ! isset( $defs[ $name ] ) ) {
                        return new WP_Error( 'unknown_block', sprintf( 'Unknown block "%s". Blocks: %s.', $input['block'], implode( ', ', array_map( array( 'SNN_Native_Tree', 'short_name' ), array_keys( $defs ) ) ) ), array( 'status' => 404 ) );
                    }
                    return snn_native_block_detail( $name );
                }
                if ( ! empty( $input['topic'] ) ) {
                    return snn_native_topic( (string) $input['topic'], trim( (string) ( $input['search'] ?? '' ) ) );
                }
                return array( 'blocks' => snn_native_blocks_overview(), 'topics' => snn_native_topics() );
            },
            'permission_callback' => function() {
                return current_user_can( 'edit_posts' );
            },
            'meta' => array(
                'show_in_rest' => true,
                'readonly'     => true,
                'destructive'  => false,
                'idempotent'   => true,
            ),
        )
    );
}

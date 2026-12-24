<?php
/**
 * Component abilities (features/components.php): list the components, create one (a master from block markup or an
 * HTML design, with its properties), and put an instance on a post.
 *
 *   snn/list-components   read: every component with its properties (id, label, kind of value, what it binds) and slots
 *   snn/create-component  write (master capability): a master, its properties and slots
 *   snn/insert-component  write (edit the post): an instance with prop values and slot content, appended or prepended
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_abilities_api_init', 'snn_register_component_abilities' );
function snn_register_component_abilities() {
	if ( ! class_exists( 'SNN_Components' ) ) {
		return;
	}

	wp_register_ability(
		'snn/list-components',
		array(
			'label'               => __( 'List Components', 'snn' ),
			'description'         => __( 'Returns the reusable components of this site: id, title, status, the properties a page may set on an instance (id, label, group, type value or variant, the choices of a variant, and the block and attribute path each property writes), the master value of each property, and the slots (named areas filled with blocks). Use snn/insert-component to place one on a post.', 'snn' ),
			'category'            => 'content',
			'input_schema'        => array( 'type' => 'object', 'properties' => array() ),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => function () {
				$posts = get_posts( array( 'post_type' => SNN_Components::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => 500, 'orderby' => 'title', 'order' => 'ASC' ) );
				return array( 'components' => array_map( array( 'SNN_Components', 'describe' ), $posts ) );
			},
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'meta'                => array( 'show_in_rest' => true, 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		)
	);

	wp_register_ability(
		'snn/create-component',
		array(
			'label'               => __( 'Create Component', 'snn' ),
			'description'         => __( 'Creates a reusable component (a master). Give the blocks in "blocks" as snn/build-page takes them (or block markup in "content"). Every block gets a node ID; give a block a node ID yourself with "snnNodeId":"n_xxxx" in its set (n_ and 4 to 16 lowercase letters or digits) to bind properties to it. "props": [ { id (p_ + lowercase), label, group, desc, type: "value" or "variant", bindings: [ { node, path } ], options (variant: [ { value, label, classes: [global class ids], sets: [ { node, path, value } ] } ]), default (variant) } ]. A path is any attribute of the block (content, text, color, paddingTop ...), a view value (responsive.tablet.gap), a state value (states.hover.base.backgroundColor) or a bundle: @image, @link, @padding, @margin, @radius, @visible. Mark a client-editable area with <!-- wp:snn/component-slot {"name":"body","label":"Body"} -->default blocks<!-- /wp:snn/component-slot -->. Admins only.', 'snn' ),
			'category'            => 'content',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'title' ),
				'properties' => array(
					'title'   => array( 'type' => 'string' ),
					'blocks'  => array( 'type' => array( 'array', 'object' ), 'description' => 'The blocks of the master, as in snn/build-page.' ),
					'content' => array( 'type' => 'string', 'description' => 'Block markup of the master, instead of blocks.' ),
					'props'   => array( 'type' => 'array' ),
					'status'  => array( 'type' => 'string', 'enum' => array( 'publish', 'draft' ), 'default' => 'publish' ),
				),
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => 'snn_ability_create_component',
			'permission_callback' => function () {
				return SNN_Components::can_edit_masters();
			},
			'meta'                => array( 'show_in_rest' => true, 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
		)
	);

	wp_register_ability(
		'snn/update-component',
		array(
			'label'               => __( 'Update Component', 'snn' ),
			'description'         => __( 'Changes the title or the properties of a component. props replaces the whole list, in the shape snn/create-component takes and snn/list-components returns. The blocks of a component are changed with snn/edit-page, with the component id as post_id. Admins only.', 'snn' ),
			'category'            => 'content',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'component_id' ),
				'properties' => array(
					'component_id' => array( 'type' => 'integer' ),
					'title'        => array( 'type' => 'string' ),
					'props'        => array( 'type' => 'array' ),
				),
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => 'snn_ability_update_component',
			'permission_callback' => function () {
				return SNN_Components::can_edit_masters();
			},
			'meta'                => array( 'show_in_rest' => true, 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
		)
	);

	wp_register_ability(
		'snn/insert-component',
		array(
			'label'               => __( 'Insert Component', 'snn' ),
			'description'         => __( 'Places an instance of a component on a post or page: "props" sets the properties the component exposes (id => value; a variant takes one of its choice values; a bundle takes an object, @visible a boolean), "slots" fills its named areas (name => SNN block markup). Unknown properties are dropped. The instance is added at the end of the post, or at the start with position "start". Use snn/list-components first.', 'snn' ),
			'category'            => 'content',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'post_id', 'component_id' ),
				'properties' => array(
					'post_id'      => array( 'type' => 'integer' ),
					'component_id' => array( 'type' => 'integer' ),
					'props'        => array( 'type' => 'object' ),
					'slots'        => array( 'type' => 'object' ),
					'position'     => array( 'type' => 'string', 'enum' => array( 'end', 'start' ), 'default' => 'end' ),
				),
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => 'snn_ability_insert_component',
			'permission_callback' => function ( $input ) {
				$post_id = is_array( $input ) ? (int) ( $input['post_id'] ?? 0 ) : 0;
				return $post_id && current_user_can( 'edit_post', $post_id );
			},
			'meta'                => array( 'show_in_rest' => true, 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
		)
	);
}

/** Gives every SNN block (not components or slots) a node ID it does not have. */
function snn_component_add_nodes( array $blocks ) {
	foreach ( $blocks as &$b ) {
		$name = (string) ( $b['blockName'] ?? '' );
		if ( 0 === strpos( $name, 'snn/' ) && ! in_array( $name, array( SNN_Components::BLOCK, SNN_Components::SLOT ), true ) && empty( $b['attrs'][ SNN_Components::NODE_ATTR ] ) ) {
			$b['attrs'][ SNN_Components::NODE_ATTR ] = SNN_Components::new_node();
		}
		if ( ! empty( $b['innerBlocks'] ) ) {
			$b['innerBlocks'] = snn_component_add_nodes( $b['innerBlocks'] );
		}
	}
	unset( $b );
	return $blocks;
}

function snn_ability_create_component( $input ) {
	$input   = is_array( $input ) ? $input : array();
	$title   = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
	$content = (string) ( $input['content'] ?? '' );
	if ( ! empty( $input['blocks'] ) || '' !== trim( $content ) ) {
		$errors  = array();
		$blocks  = SNN_Native_Tree::to_blocks( ! empty( $input['blocks'] ) ? $input['blocks'] : $content, $errors );
		$errors  = array_merge( $errors, SNN_Native_Tree::structure_errors( $blocks ) );
		if ( $errors ) {
			return SNN_Native_Check::fail( $errors );
		}
		$content = serialize_blocks( $blocks );
	}
	if ( '' === $title || '' === trim( $content ) ) {
		return new WP_Error( 'snn_component_input', __( 'A title and the blocks are needed.', 'snn' ), array( 'status' => 400 ) );
	}
	$content = serialize_blocks( snn_component_add_nodes( parse_blocks( $content ) ) );
	$id      = wp_insert_post(
		array(
			'post_type'    => SNN_Components::POST_TYPE,
			'post_status'  => 'draft' === ( $input['status'] ?? '' ) ? 'draft' : 'publish',
			'post_title'   => $title,
			'post_content' => wp_slash( $content ),
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	$props = SNN_Components::clean_props( is_array( $input['props'] ?? null ) ? $input['props'] : array() );
	update_post_meta( $id, SNN_Components::META_PROPS, wp_slash( wp_json_encode( $props ) ) );
	// Bindings to nodes that are not in the master are reported, so a caller can fix them.
	$described = SNN_Components::describe( get_post( $id ) );
	$missing   = array();
	foreach ( $described['props'] as $p ) {
		foreach ( $p['bindings'] as $b ) {
			if ( $b['missing'] ) {
				$missing[] = $p['id'] . ' → ' . $b['node'];
			}
		}
	}
	return array(
		'id'              => $id,
		'component'       => $described,
		'missingBindings' => $missing,
		'editUrl'         => admin_url( 'post.php?post=' . $id . '&action=edit' ),
	);
}

function snn_ability_insert_component( $input ) {
	$input   = is_array( $input ) ? $input : array();
	$post_id = (int) ( $input['post_id'] ?? 0 );
	$cid     = (int) ( $input['component_id'] ?? 0 );
	$post    = get_post( $post_id );
	$master  = get_post( $cid );
	if ( ! $post || ! $master || SNN_Components::POST_TYPE !== $master->post_type || 'trash' === $master->post_status ) {
		return new WP_Error( 'snn_component_input', __( 'Unknown post or component.', 'snn' ), array( 'status' => 404 ) );
	}
	if ( $post_id === $cid ) {
		return new WP_Error( 'snn_component_cycle', __( 'A component cannot contain itself.', 'snn' ), array( 'status' => 400 ) );
	}
	$values = SNN_Components::clean_instance_props( is_array( $input['props'] ?? null ) ? $input['props'] : array(), SNN_Components::props( $cid ) );
	$slots  = is_array( $input['slots'] ?? null ) ? $input['slots'] : array();
	$inner  = '';
	foreach ( SNN_Components::slots( $cid ) as $slot ) {
		$markup = array_key_exists( $slot['name'], $slots ) ? (string) $slots[ $slot['name'] ] : $slot['content'];
		$attrs  = wp_json_encode( array( 'name' => $slot['name'], 'label' => $slot['label'], 'allowedBlocks' => $slot['allowedBlocks'] ) );
		$inner .= '<!-- wp:snn/component-slot ' . $attrs . ' -->' . $markup . '<!-- /wp:snn/component-slot -->';
	}
	$attrs = wp_json_encode( array( 'componentId' => $cid, 'props' => (object) $values ) );
	$block = '' === $inner ? '<!-- wp:snn/component ' . $attrs . ' /-->' : '<!-- wp:snn/component ' . $attrs . ' -->' . $inner . '<!-- /wp:snn/component -->';
	$content = 'start' === ( $input['position'] ?? 'end' ) ? $block . "\n\n" . $post->post_content : $post->post_content . "\n\n" . $block;
	$saved   = wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $content ) ), true );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	return array(
		'post_id'    => $post_id,
		'props'      => (object) $values,
		'dropped'    => array_values( array_diff( array_keys( is_array( $input['props'] ?? null ) ? $input['props'] : array() ), array_keys( $values ) ) ),
		'slots'      => wp_list_pluck( SNN_Components::slots( $cid ), 'name' ),
		'previewUrl' => get_permalink( $post_id ),
	);
}

function snn_ability_update_component( $input ) {
	$post = get_post( (int) ( $input['component_id'] ?? 0 ) );
	if ( ! $post || SNN_Components::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
		return new WP_Error( 'snn_component_input', __( 'Unknown component.', 'snn' ), array( 'status' => 404 ) );
	}
	if ( isset( $input['props'] ) ) {
		$props = SNN_Components::clean_props( (array) $input['props'] );
		if ( count( $props ) !== count( (array) $input['props'] ) ) {
			return new WP_Error( 'snn_component_props', sprintf( 'Nothing was saved: %d of %d properties are not valid (id p_ and lowercase, a label, type and bindings).', count( (array) $input['props'] ) - count( $props ), count( (array) $input['props'] ) ), array( 'status' => 400 ) );
		}
		update_post_meta( $post->ID, SNN_Components::META_PROPS, wp_slash( wp_json_encode( $props ) ) );
	}
	if ( ! empty( $input['title'] ) ) {
		wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_title' => sanitize_text_field( $input['title'] ) ) ) );
	}
	SNN_Components::purge_pages( $post->ID );
	return array( 'saved' => true, 'component' => SNN_Components::describe( get_post( $post->ID ) ), 'used_on' => count( SNN_Components::usage( $post->ID ) ) );
}

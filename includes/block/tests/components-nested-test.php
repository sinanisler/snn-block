<?php
/**
 * Nested properties (features/components.php): a property of a master bound into a nested instance (path props.<innerId>),
 * its rendering with the outer value, the stored value and the nested master's own content, the editor's description of
 * it (annotate), the stale case when the nested master drops the property, and the depth guard for masters that contain
 * themselves.
 *
 * Run:
 *   SNN_WP_LOAD=/srv/projects/snn-block/wp-load.php php includes/block/tests/components-nested-test.php
 */

$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
$_SERVER['HTTP_HOST']   = 'blocks.local';
$_SERVER['SERVER_NAME'] = 'blocks.local';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$pass    = 0;
$fail    = 0;
$cleanup = array();

function ct( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	if ( $ok ) {
		++$pass;
		echo 'PASS ' . $name . "\n";
	} else {
		++$fail;
		echo 'FAIL ' . $name . ( '' !== $detail ? ' — ' . ( is_string( $detail ) ? $detail : wp_json_encode( $detail ) ) : '' ) . "\n";
	}
}

function ct_master( $title, $content, array $props ) {
	global $cleanup;
	$id = wp_insert_post(
		array(
			'post_type'    => SNN_Components::POST_TYPE,
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => wp_slash( $content ),
		)
	);
	update_post_meta( $id, SNN_Components::META_PROPS, wp_slash( wp_json_encode( $props ) ) );
	$cleanup[] = $id;
	return $id;
}

function ct_render( $markup ) {
	SNN_Components::reset_request();
	return do_blocks( $markup );
}

function ct_inst( $id, array $props = array() ) {
	return '<!-- wp:snn/component ' . wp_json_encode( array( 'componentId' => $id, 'props' => (object) $props ) ) . ' /-->';
}

$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admins[0]->ID );

/* ---------------- Paths and cleaning ---------------- */
ct( 'snn/component registers snnNodeId, so a nested instance can be a binding target', isset( WP_Block_Type_Registry::get_instance()->get_registered( 'snn/component' )->attributes['snnNodeId'] ) );
ct( 'clean_path accepts props.<innerPropId>', 'props.p_title' === SNN_Components::clean_path( 'props.p_title' ) );
ct( 'clean_path still accepts the whole props object', 'props' === SNN_Components::clean_path( 'props' ) );
$bad_props = array( 'props.@padding', 'props.@image', 'props.a.b', 'props.', 'props.<x>', 'props.@', 'props.' . str_repeat( 'a', 70 ) );
$all_refused = true;
foreach ( $bad_props as $p ) {
	$all_refused = $all_refused && '' === SNN_Components::clean_path( $p );
}
ct( 'clean_path refuses bundles, deeper paths and bad names under props (' . count( $bad_props ) . ')', $all_refused );

$clean = SNN_Components::clean_props(
	array(
		array( 'id' => 'p_link', 'bindings' => array( array( 'node' => 'n_nest0001', 'path' => 'props.p_head' ) ) ),
		array(
			'id'      => 'p_v',
			'type'    => 'variant',
			'options' => array(
				array(
					'value' => 'a',
					'sets'  => array(
						array( 'node' => 'n_aaaa1111', 'path' => 'props.p_x', 'value' => 'y' ),
						array( 'node' => 'n_aaaa1111', 'path' => 'content', 'value' => 'y' ),
					),
				),
			),
		),
	)
);
ct( 'props: a binding keeps its nested property path', 'props.p_head' === $clean[0]['bindings'][0]['path'] );
ct( 'variant: sets never reach into a nested instance', 1 === count( $clean[1]['options'][0]['sets'] ) && 'content' === $clean[1]['options'][0]['sets'][0]['path'] );

/* ---------------- Masters: an inner master and an outer one that holds an instance of it ---------------- */
$inner = ct_master(
	'Nested inner',
	'<!-- wp:snn/text {"snnNodeId":"n_inr00001","content":"Inner default"} /-->',
	array( array( 'id' => 'p_head', 'label' => 'Heading', 'bindings' => array( array( 'node' => 'n_inr00001', 'path' => 'content' ) ) ) )
);
$outer = ct_master(
	'Nested outer',
	'<!-- wp:snn/container {"snnNodeId":"n_out00001"} --><!-- wp:snn/component {"snnNodeId":"n_nest0001","componentId":' . $inner . ',"props":{}} /--><!-- /wp:snn/container -->',
	array( array( 'id' => 'p_label', 'label' => 'Label', 'bindings' => array( array( 'node' => 'n_nest0001', 'path' => 'props.p_head' ) ) ) )
);
$outer_stored = ct_master(
	'Nested outer stored',
	'<!-- wp:snn/component {"snnNodeId":"n_nest0002","componentId":' . $inner . ',"props":{"p_head":"Stored"}} /-->',
	array( array( 'id' => 'p_label', 'label' => 'Label', 'bindings' => array( array( 'node' => 'n_nest0002', 'path' => 'props.p_head' ) ) ) )
);

$html = ct_render( ct_inst( $outer, array( 'p_label' => 'Hello outer' ) ) );
ct( 'render: the outer value reaches the nested instance and replaces its own content', false !== strpos( $html, 'Hello outer' ) && false === strpos( $html, 'Inner default' ), $html );
$html = ct_render( ct_inst( $outer ) );
ct( 'render: with no outer value, the nested master\'s own content shows', false !== strpos( $html, 'Inner default' ) );
$html = ct_render( ct_inst( $outer_stored ) );
ct( 'render: with no outer value, the value stored on the nested instance shows', false !== strpos( $html, 'Stored' ) && false === strpos( $html, 'Inner default' ) );
$html = ct_render( ct_inst( $outer_stored, array( 'p_label' => 'Outer wins' ) ) );
ct( 'render: the outer value wins over the value stored on the nested instance', false !== strpos( $html, 'Outer wins' ) && false === strpos( $html, 'Stored' ) );

/* ---------------- Describe (what the editor reads) ---------------- */
$d = SNN_Components::describe( get_post( $outer ) );
$b = $d['props'][0]['bindings'][0];
ct( 'describe: a nested binding names the nested master and its property', 'p_head' === ( $b['inner']['prop']['id'] ?? '' ) && $inner === ( $b['inner']['componentId'] ?? 0 ) && 'Nested inner' === ( $b['inner']['title'] ?? '' ) );
ct( 'describe: the nested property is described with the block it is on', 'snn/text' === ( $b['inner']['prop']['bindings'][0]['block'] ?? '' ) );
ct( 'describe: a working nested binding is not missing', false === $b['missing'] );
ct( 'describe: the placeholder for a nested property with no value of its own is the nested master\'s value', 'Inner default' === $d['props'][0]['master'], $d['props'][0]['master'] ?? null );
$d_stored = SNN_Components::describe( get_post( $outer_stored ) );
ct( 'describe: the placeholder is the stored value when the instance has one', 'Stored' === $d_stored['props'][0]['master'] );

$inner_bare = ct_master( 'Nested bare', '<!-- wp:snn/text {"snnNodeId":"n_bare0001","content":"x"} /-->', array() );
$outer_bare = ct_master(
	'Nested outer bare',
	'<!-- wp:snn/component {"snnNodeId":"n_nest0003","componentId":' . $inner_bare . ',"props":{}} /-->',
	array( array( 'id' => 'p_label', 'bindings' => array( array( 'node' => 'n_nest0003', 'path' => 'props.p_head' ) ) ) )
);
$d_bare = SNN_Components::describe( get_post( $outer_bare ) );
ct( 'describe: a binding to a property the nested master no longer has is missing', true === $d_bare['props'][0]['bindings'][0]['missing'] && ! isset( $d_bare['props'][0]['bindings'][0]['inner'] ) );

$not_instance = ct_master(
	'Nested not instance',
	'<!-- wp:snn/container {"snnNodeId":"n_out00002"} /-->',
	array( array( 'id' => 'p_label', 'bindings' => array( array( 'node' => 'n_out00002', 'path' => 'props.p_head' ) ) ) )
);
$d_ni = SNN_Components::describe( get_post( $not_instance ) );
ct( 'describe: props.<id> on a block that is not an instance is missing', true === $d_ni['props'][0]['bindings'][0]['missing'] );

/* ---------------- A master that holds itself ---------------- */
$cyc = ct_master( 'Nested cycle', '', array( array( 'id' => 'p_c', 'bindings' => array( array( 'node' => 'n_cyc00001', 'path' => 'props.p_c' ) ) ) ) );
wp_update_post(
	array(
		'ID'           => $cyc,
		'post_content' => wp_slash( '<!-- wp:snn/component {"snnNodeId":"n_cyc00001","componentId":' . $cyc . ',"props":{}} /-->' ),
	)
);
$d_cyc = SNN_Components::describe( get_post( $cyc ) );
ct( 'describe stops at a master that contains itself', is_array( $d_cyc ) && isset( $d_cyc['props'][0] ) );
$cyc_html = ct_render( ct_inst( $cyc ) );
ct( 'render stops at a master that contains itself', is_string( $cyc_html ) );

/* ---------------- Cleanup ---------------- */
foreach ( $cleanup as $id ) {
	wp_delete_post( $id, true );
}

echo "\n" . $pass . ' passed, ' . $fail . " failed\n";
exit( $fail ? 1 : 0 );

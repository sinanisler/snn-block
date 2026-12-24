<?php
/**
 * Components (features/components.php): storage cleaning, binding paths, rendering with instance values (content, Style,
 * views, states, bundles, @visible, variants), slots (fill, default, nested), cycles, repeated IDs, query loops and
 * dynamic data, security (bad paths, unknown props, values the block's own cleaning refuses), capabilities, the REST
 * routes, detach (resolve), unique node IDs and usage.
 *
 * Run:
 *   SNN_WP_LOAD=/srv/projects/snn-block/wp-load.php php includes/block/tests/components-test.php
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

function ct_inst( $id, array $props = array(), $inner = '' ) {
	$attrs = wp_json_encode( array( 'componentId' => $id, 'props' => (object) $props ) );
	return '' === $inner ? '<!-- wp:snn/component ' . $attrs . ' /-->' : '<!-- wp:snn/component ' . $attrs . ' -->' . $inner . '<!-- /wp:snn/component -->';
}

$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admins[0]->ID );

/* ---------------- Registration ---------------- */
ct( 'post type snn_component is registered, not public, in REST', post_type_exists( 'snn_component' ) && ! get_post_type_object( 'snn_component' )->public && get_post_type_object( 'snn_component' )->show_in_rest );
ct( 'post type supports revisions', post_type_supports( 'snn_component', 'revisions' ) );
ct( 'blocks snn/component and snn/component-slot are registered', WP_Block_Type_Registry::get_instance()->is_registered( 'snn/component' ) && WP_Block_Type_Registry::get_instance()->is_registered( 'snn/component-slot' ) );
$all_have = true;
foreach ( array_keys( SNN_Blocks::definitions() ) as $name ) {
	$all_have = $all_have && isset( WP_Block_Type_Registry::get_instance()->get_registered( $name )->attributes['snnNodeId'] );
}
ct( 'every SNN block (and so every future one) has the snnNodeId attribute', $all_have );
ct( 'snnNodeId is cleaned (bad value dropped)', '' === SNN_Blocks::clean( array( 'snnNodeId' => '<b>' ), 'snn/text' )['snnNodeId'] && 'n_abcd1234' === SNN_Blocks::clean( array( 'snnNodeId' => 'n_abcd1234' ), 'snn/text' )['snnNodeId'] );

/* ---------------- Paths ---------------- */
$good = array( 'content', 'text', 'color', 'paddingTop', '@image', '@link', '@padding', '@margin', '@radius', '@visible', 'responsive.tablet.gap', 'responsive.mobile.@padding', 'states.hover.base.backgroundColor', 'states.hover.mobile.color', 'states.focus.css', 'globalClasses', 'conditions', 'gsapTweens', 'customCss', 'tagName' );
$bad  = array( '', 'a.b', 'responsive.tablet', 'states.hover.base', '@nope', 'responsive.tablet.@visible', '../x', 'con tent', 'states.hover.base.<x>', str_repeat( 'a', 200 ) );
$ok   = true;
foreach ( $good as $p ) {
	$ok = $ok && SNN_Components::clean_path( $p ) === $p;
}
ct( 'clean_path accepts every attribute, view, state and bundle path (' . count( $good ) . ')', $ok );
$ok = true;
foreach ( $bad as $p ) {
	$ok = $ok && '' === SNN_Components::clean_path( $p );
}
ct( 'clean_path refuses malformed paths (' . count( $bad ) . ')', $ok );

/* ---------------- Props cleaning ---------------- */
$clean = SNN_Components::clean_props(
	array(
		array( 'id' => 'p_title', 'label' => '<b>Title</b>', 'bindings' => array( array( 'node' => 'n_aaaa1111', 'path' => 'content' ), array( 'node' => 'n_aaaa1111', 'path' => 'content' ), array( 'node' => 'bad', 'path' => 'content' ), array( 'node' => 'n_aaaa1111', 'path' => 'x.y' ) ) ),
		array( 'id' => 'p_title', 'label' => 'Dup' ),
		array( 'id' => '9bad' ),
		array( 'id' => 'p_style', 'type' => 'variant', 'default' => 'nope', 'options' => array( array( 'value' => 'Primary', 'label' => 'Primary', 'classes' => array( 'abc', '<x>' ) ), array( 'value' => 'primary' ) ), 'bindings' => array( array( 'node' => 'n_aaaa1111', 'path' => 'globalClasses' ) ) ),
	)
);
ct( 'props: duplicate and invalid IDs dropped', 2 === count( $clean ) && 'p_title' === $clean[0]['id'] && 'p_style' === $clean[1]['id'] );
ct( 'props: label stripped of HTML', 'Title' === $clean[0]['label'] );
ct( 'props: bindings deduped, bad nodes and paths dropped', 1 === count( $clean[0]['bindings'] ) );
ct( 'variant: duplicate option values dropped, default falls back to first', 1 === count( $clean[1]['options'] ) && 'primary' === $clean[1]['default'] );
ct( 'variant: class ids sanitized', array( 'abc', 'x' ) === $clean[1]['options'][0]['classes'] );
$many = array();
for ( $i = 0; $i < 150; $i++ ) {
	$many[] = array( 'id' => 'p_' . $i );
}
ct( 'props: at most 100 kept', 100 === count( SNN_Components::clean_props( $many ) ) );
ct( 'meta sanitize_callback stores cleaned JSON', '[{"id":"p_a","label":"p_a","group":"","desc":"","type":"value","bindings":[]}]' === SNN_Components::sanitize_props_json( '[{"id":"p_a","junk":1}]' ) );

/* ---------------- Rendering: a card master ---------------- */
$card = '<!-- wp:snn/container {"snnNodeId":"n_card0001","htmlId":"card","backgroundColor":"#ffffff","paddingTop":"10px"} -->'
	. '<!-- wp:snn/text {"snnNodeId":"n_titl0001","htmlId":"card-title","tagName":"h3","content":"Starter","color":"#111111"} /-->'
	. '<!-- wp:snn/text {"snnNodeId":"n_badg0001","htmlId":"card-badge","content":"Popular"} /-->'
	. '<!-- wp:snn/image {"snnNodeId":"n_imag0001","htmlId":"card-img","imageUrl":"https://example.com/a.jpg","altText":"A"} /-->'
	. '<!-- wp:snn/button {"snnNodeId":"n_btn00001","htmlId":"card-btn","text":"Buy","linkUrl":"https://example.com/buy"} /-->'
	. '<!-- /wp:snn/container -->';
$props = array(
	array( 'id' => 'p_title', 'label' => 'Title', 'group' => 'Content', 'bindings' => array( array( 'node' => 'n_titl0001', 'path' => 'content' ), array( 'node' => 'n_btn00001', 'path' => 'linkAriaLabel' ) ) ),
	array( 'id' => 'p_accent', 'label' => 'Accent', 'group' => 'Style', 'bindings' => array( array( 'node' => 'n_card0001', 'path' => 'backgroundColor' ), array( 'node' => 'n_titl0001', 'path' => 'states.hover.base.color' ) ) ),
	array( 'id' => 'p_tab_gap', 'label' => 'Tablet padding', 'bindings' => array( array( 'node' => 'n_card0001', 'path' => 'responsive.tablet.paddingTop' ) ) ),
	array( 'id' => 'p_pad', 'label' => 'Padding', 'bindings' => array( array( 'node' => 'n_card0001', 'path' => '@padding' ) ) ),
	array( 'id' => 'p_img', 'label' => 'Image', 'bindings' => array( array( 'node' => 'n_imag0001', 'path' => '@image' ) ) ),
	array( 'id' => 'p_link', 'label' => 'Link', 'bindings' => array( array( 'node' => 'n_btn00001', 'path' => '@link' ) ) ),
	array( 'id' => 'p_badge', 'label' => 'Show badge', 'bindings' => array( array( 'node' => 'n_badg0001', 'path' => '@visible' ) ) ),
	array( 'id' => 'p_btn', 'label' => 'Button text', 'bindings' => array( array( 'node' => 'n_btn00001', 'path' => 'text' ) ) ),
	array( 'id' => 'p_attrs', 'label' => 'Attributes', 'bindings' => array( array( 'node' => 'n_btn00001', 'path' => 'customAttributes' ) ) ),
	array( 'id' => 'p_css', 'label' => 'CSS', 'bindings' => array( array( 'node' => 'n_card0001', 'path' => 'customCss' ) ) ),
);
$cid = ct_master( 'Test Card', $card, $props );

$plain = ct_render( ct_inst( $cid ) );
ct( 'instance with no props renders the master as it is', false !== strpos( $plain, '>Starter</h3>' ) && false !== strpos( $plain, 'Popular' ) && false !== strpos( $plain, 'id="card"' ) );
ct( 'instance prints no wrapper of its own', 0 === strpos( trim( preg_replace( '#<style>.*?</style>#s', '', $plain ) ), '<div' ) && false === strpos( $plain, 'wp-block-snn-component' ) );
ct( 'master value equals direct rendering of the same blocks', $plain === ( function () use ( $card ) { SNN_Components::reset_request(); return do_blocks( $card ); } )() );

$html = ct_render( ct_inst( $cid, array( 'p_title' => 'Agency Pro', 'p_accent' => '#ff0055', 'p_tab_gap' => '40px', 'p_pad' => array( 'paddingTop' => '22px', 'paddingLeft' => '7px' ), 'p_img' => array( 'imageUrl' => 'https://example.com/b.jpg', 'altText' => 'B alt' ), 'p_link' => array( 'linkUrl' => 'https://example.com/pro', 'linkNewTab' => true ), 'p_badge' => false, 'p_btn' => 'Go Pro' ) ) );
ct( 'content prop rewrites the text', false !== strpos( $html, '>Agency Pro</h3>' ) && false === strpos( $html, 'Starter' ) );
ct( '1-to-many: same prop also writes the button aria-label', false !== strpos( $html, 'aria-label="Agency Pro"' ) );
ct( 'style prop rewrites the background color', false !== stripos( $html, 'background-color:#ff0055' ) );
ct( 'state prop writes the :hover rule', (bool) preg_match( '/:hover[^{]*\{[^}]*color:#ff0055/i', $html ), substr( $html, 0, 600 ) );
ct( 'view prop writes the tablet media rule', (bool) preg_match( '/@media[^{]*\{[^}]*padding-top:40px/', $html ) );
ct( '@padding bundle writes only the sides given', false !== strpos( $html, 'padding-top:22px' ) && false !== strpos( $html, 'padding-left:7px' ) );
ct( '@image bundle writes url and alt', false !== strpos( $html, 'https://example.com/b.jpg' ) && false !== strpos( $html, 'alt="B alt"' ) );
ct( '@link bundle writes url and new tab', false !== strpos( $html, 'href="https://example.com/pro"' ) && false !== strpos( $html, 'target="_blank"' ) );
ct( '@visible false drops the block (no HTML)', false === strpos( $html, 'Popular' ) && false === strpos( $html, 'card-badge' ) );
ct( 'own attribute (button text) rewritten', false !== strpos( $html, 'Go Pro' ) );

$one = ct_render( ct_inst( $cid, array( 'p_pad' => '5px' ) ) );
ct( '@padding with one value sets every side', 4 === substr_count( $one, ':5px' ) || ( false !== strpos( $one, 'padding-top:5px' ) && false !== strpos( $one, 'padding-left:5px' ) && false !== strpos( $one, 'padding-bottom:5px' ) && false !== strpos( $one, 'padding-right:5px' ) ) );

/* ---------------- Security ---------------- */
$evil = ct_render( ct_inst( $cid, array( 'p_title' => '<script>alert(1)</script><b>ok</b>', 'p_attrs' => array( array( 'name' => 'onclick', 'value' => 'alert(1)' ), array( 'name' => 'data-x', 'value' => '1' ) ), 'p_css' => '</style><script>alert(2)</script>', 'p_accent' => 'red;}</style><script>x</script>', 'p_unknown' => 'zzz' ) ) );
ct( 'script in a text prop is removed by the block cleaning', false === strpos( $evil, '<script>alert(1)' ) );
ct( 'event-handler custom attribute refused, data- kept', false === stripos( $evil, 'onclick' ) && false !== strpos( $evil, 'data-x="1"' ) );
ct( 'custom CSS prop cannot close the style element', false === strpos( $evil, '<script>alert(2)' ) );
ct( 'style value cannot break out of the rule', false === strpos( $evil, '<script>x' ) );
ct( 'unknown prop is ignored', false === strpos( $evil, 'zzz' ) );
ct( 'instance props cleaned against master', array( 'p_title' => 'x' ) === SNN_Components::clean_instance_props( array( 'p_title' => 'x', 'p_none' => 1 ), SNN_Components::props( $cid ) ) );
ct( 'nested arrays deeper than 4 are cut', null === SNN_Components::clean_value( array( array( array( array( array( 1 ) ) ) ) ) )[0][0][0][0] );

/* ---------------- Repeated IDs ---------------- */
$two = ct_render( ct_inst( $cid ) . ct_inst( $cid ) . ct_inst( $cid ) );
ct( 'three copies: IDs stay unique (card, card-2, card-3)', 1 === substr_count( $two, 'id="card"' ) && 1 === substr_count( $two, 'id="card-2"' ) && 1 === substr_count( $two, 'id="card-3"' ) );

/* ---------------- Variants ---------------- */
$gc = SNN_Global_Classes::get();
$gc_id = '';
foreach ( (array) ( $gc["classes"] ?? array() ) as $c ) {
	if ( ! empty( $c['id'] ) ) {
		$gc_id = $c['id'];
		$gc_name = $c['name'];
		break;
	}
}
$vprops = array(
	array(
		'id'       => 'p_style',
		'label'    => 'Style',
		'type'     => 'variant',
		'default'  => 'light',
		'bindings' => array( array( 'node' => 'n_card0001', 'path' => 'globalClasses' ) ),
		'options'  => array(
			array( 'value' => 'light', 'label' => 'Light', 'classes' => array(), 'sets' => array( array( 'node' => 'n_card0001', 'path' => 'backgroundColor', 'value' => '#fafafa' ) ) ),
			array( 'value' => 'dark', 'label' => 'Dark', 'classes' => $gc_id ? array( $gc_id ) : array(), 'sets' => array( array( 'node' => 'n_card0001', 'path' => 'backgroundColor', 'value' => '#101010' ), array( 'node' => 'n_titl0001', 'path' => 'color', 'value' => '#eeeeee' ) ) ),
		),
	),
	array( 'id' => 'p_bg', 'label' => 'Background', 'bindings' => array( array( 'node' => 'n_card0001', 'path' => 'backgroundColor' ) ) ),
);
$vid = ct_master( 'Test Variant', $card, $vprops );
$v0  = ct_render( ct_inst( $vid ) );
ct( 'variant default choice applies when instance picks none', false !== stripos( $v0, 'background-color:#fafafa' ) );
$v1 = ct_render( ct_inst( $vid, array( 'p_style' => 'dark' ) ) );
ct( 'variant choice sets values on several blocks', false !== stripos( $v1, 'background-color:#101010' ) && false !== stripos( $v1, 'color:#eeeeee' ) );
if ( $gc_id ) {
	ct( 'variant choice adds its global class', false !== strpos( $v1, $gc_name ) );
} else {
	ct( 'variant choice adds its global class (no class on site: checked through apply)', in_array( 'gc1', SNN_Components::apply( parse_blocks( $card ), array( 'sets' => array(), 'classes' => array( 'n_card0001' => array( 'gc1' ) ), 'hidden' => array() ) )[0]['attrs']['globalClasses'], true ) );
}
$v2 = ct_render( ct_inst( $vid, array( 'p_style' => 'dark', 'p_bg' => '#00ff00' ) ) );
ct( 'an explicit prop wins over the variant choice', false !== stripos( $v2, 'background-color:#00ff00' ) && false === stripos( $v2, '#101010' ) );
$v3 = ct_render( ct_inst( $vid, array( 'p_style' => 'nope' ) ) );
ct( 'unknown variant choice falls back to default', false !== stripos( $v3, '#fafafa' ) );

/* ---------------- Slots ---------------- */
$wrap = '<!-- wp:snn/section {"snnNodeId":"n_sect0001","htmlId":"wrap"} -->'
	. '<!-- wp:snn/text {"snnNodeId":"n_head0001","content":"Header"} /-->'
	. '<!-- wp:snn/component-slot {"name":"body","label":"Body","allowedBlocks":["snn/text","snn/button"]} --><!-- wp:snn/text {"content":"Default body"} /--><!-- /wp:snn/component-slot -->'
	. '<!-- wp:snn/component-slot {"name":"aside"} --><!-- wp:snn/text {"content":"Default aside"} /--><!-- /wp:snn/component-slot -->'
	. '<!-- /wp:snn/section -->';
$sid = ct_master( 'Test Slots', $wrap, array() );
$s0  = ct_render( ct_inst( $sid ) );
ct( 'slot without a fill renders the default content', false !== strpos( $s0, 'Default body' ) && false !== strpos( $s0, 'Default aside' ) );
$s1 = ct_render( ct_inst( $sid, array(), '<!-- wp:snn/component-slot {"name":"body"} --><!-- wp:snn/text {"content":"Client body"} /--><!-- /wp:snn/component-slot -->' ) );
ct( 'slot fill replaces default content, other slot keeps default', false !== strpos( $s1, 'Client body' ) && false === strpos( $s1, 'Default body' ) && false !== strpos( $s1, 'Default aside' ) );
$s2 = ct_render( ct_inst( $sid, array(), '<!-- wp:snn/component-slot {"name":"aside"} /-->' ) );
ct( 'an empty fill present means empty (client removed it)', false === strpos( $s2, 'Default aside' ) && false !== strpos( $s2, 'Default body' ) );
ct( 'slot prints no wrapper element', false === strpos( $s1, 'wp-block-snn-component-slot' ) );
$slots = SNN_Components::slots( $sid );
ct( 'slots() lists name, label, allowedBlocks and default markup', 2 === count( $slots ) && 'body' === $slots[0]['name'] && 'Body' === $slots[0]['label'] && array( 'snn/text', 'snn/button' ) === $slots[0]['allowedBlocks'] && false !== strpos( $slots[0]['content'], 'Default body' ) );

// Nested: the slot master contains the card component; the card is used inside a slot fill too.
$nest = '<!-- wp:snn/div {"snnNodeId":"n_nest0001"} -->' . ct_inst( $cid, array( 'p_title' => 'Inner card' ) ) . '<!-- wp:snn/component-slot {"name":"extra"} --><!-- wp:snn/text {"content":"Extra default"} /--><!-- /wp:snn/component-slot --><!-- /wp:snn/div -->';
$nid  = ct_master( 'Test Nested', $nest, array() );
$n0   = ct_render( ct_inst( $nid, array(), '<!-- wp:snn/component-slot {"name":"extra"} -->' . ct_inst( $sid, array(), '<!-- wp:snn/component-slot {"name":"body"} --><!-- wp:snn/text {"content":"Deep body"} /--><!-- /wp:snn/component-slot -->' ) . '<!-- /wp:snn/component-slot -->' ) );
ct( 'nested component renders with its own props', false !== strpos( $n0, 'Inner card' ) );
ct( 'component in a slot fill renders, its own slot fill is used (frames kept apart)', false !== strpos( $n0, 'Deep body' ) && false !== strpos( $n0, 'Default aside' ) && false === strpos( $n0, 'Extra default' ) );

/* ---------------- Cycles ---------------- */
$cyc   = ct_master( 'Test Cycle', '', array() );
wp_update_post( array( 'ID' => $cyc, 'post_content' => wp_slash( '<!-- wp:snn/text {"content":"Cycle top"} /-->' . ct_inst( $cyc ) ) ) );
$cy = ct_render( ct_inst( $cyc ) );
ct( 'a component inside itself renders once, no infinite loop', 1 === substr_count( $cy, 'Cycle top' ) );
$ca = ct_master( 'Test CycA', '', array() );
$cb = ct_master( 'Test CycB', '<!-- wp:snn/text {"content":"B"} /-->' . ct_inst( $ca ), array() );
wp_update_post( array( 'ID' => $ca, 'post_content' => wp_slash( '<!-- wp:snn/text {"content":"A"} /-->' . ct_inst( $cb ) ) ) );
$cab = ct_render( ct_inst( $ca ) );
ct( 'A→B→A cycle stops', 1 === substr_count( $cab, '>A<' ) && 1 === substr_count( $cab, '>B<' ) );
ct( 'missing component renders nothing', '' === trim( ct_render( ct_inst( 999999 ) ) ) );
wp_set_current_user( 0 );
$draft = ct_master( 'Test Draft', '<!-- wp:snn/text {"content":"Draft only"} /-->', array() );
wp_update_post( array( 'ID' => $draft, 'post_status' => 'draft' ) );
ct( 'draft master not rendered for visitors', false === strpos( ct_render( ct_inst( $draft ) ), 'Draft only' ) );
wp_set_current_user( $admins[0]->ID );
ct( 'draft master rendered for its editor (preview)', false !== strpos( ct_render( ct_inst( $draft ) ), 'Draft only' ) );

/* ---------------- Query loop + dynamic data ---------------- */
$posts = get_posts( array( 'post_type' => 'post', 'posts_per_page' => 2, 'post_status' => 'publish' ) );
$dyn   = ct_master( 'Test Dynamic', '<!-- wp:snn/text {"snnNodeId":"n_dyna0001","content":"T: {post_title}"} /-->', array( array( 'id' => 'p_t', 'label' => 'T', 'bindings' => array( array( 'node' => 'n_dyna0001', 'path' => 'content' ) ) ) ) );
if ( count( $posts ) >= 2 ) {
	$loop = '<!-- wp:snn/div {"query":{"enabled":true,"postType":"post","perPage":"2"}} -->' . ct_inst( $dyn, array( 'p_t' => 'Title is {post_title}' ) ) . '<!-- /wp:snn/div -->';
	$lh   = ct_render( $loop );
	ct( 'component in a query loop reads each post (dynamic tag in a prop value)', false !== strpos( $lh, 'Title is ' . esc_html( $posts[0]->post_title ) ) && false !== strpos( $lh, 'Title is ' . esc_html( $posts[1]->post_title ) ), substr( wp_strip_all_tags( $lh ), 0, 200 ) );
} else {
	ct( 'component in a query loop (skipped: fewer than 2 posts)', true );
}
$ct_page = get_posts( array( 'post_type' => 'page', 'posts_per_page' => 1 ) )[0];
$dh   = SNN_Dynamic_Data::with_post( $ct_page, function () use ( $dyn ) { return ct_render( ct_inst( $dyn ) ); } );
ct( 'dynamic tag in the master reads the page around the instance', false !== strpos( $dh, 'T: ' . esc_html( $ct_page->post_title ) ) );

/* ---------------- Detach ---------------- */
$markup = SNN_Components::resolve_markup( $sid, array(), array( 'body' => parse_blocks( '<!-- wp:snn/text {"content":"Client body"} /-->' ) ) );
ct( 'resolve: slots replaced by fill/default, no slot block left', false !== strpos( $markup, 'Client body' ) && false !== strpos( $markup, 'Default aside' ) && false === strpos( $markup, 'snn/component-slot' ) );
ct( 'resolve: node IDs removed', false === strpos( $markup, 'snnNodeId' ) );
$rc = SNN_Components::resolve_markup( $cid, array( 'p_title' => 'Detached', 'p_badge' => false ), array() );
ct( 'resolve: prop values baked in, hidden block dropped', false !== strpos( $rc, 'Detached' ) && false === strpos( $rc, 'Popular' ) );
ct( 'resolve: markup renders the same as the instance', trim( ct_render( $rc ) ) === trim( ct_render( ct_inst( $cid, array( 'p_title' => 'Detached', 'p_badge' => false ) ) ) ) );

/* ---------------- Unique node IDs ---------------- */
$dupe = ct_master( 'Test Dupe', '<!-- wp:snn/text {"snnNodeId":"n_same0001","content":"a"} /--><!-- wp:snn/text {"snnNodeId":"n_same0001","content":"b"} /-->', array() );
preg_match_all( '/"snnNodeId":"(n_[a-z0-9]+)"/', get_post( $dupe )->post_content, $m );
ct( 'saving a master gives a duplicated block a new node ID', 2 === count( $m[1] ) && $m[1][0] !== $m[1][1] && 'n_same0001' === $m[1][0] );

/* ---------------- Usage ---------------- */
$user_page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Test usage', 'post_content' => wp_slash( ct_inst( $cid ) ) ) );
$cleanup[] = $user_page;
ct( 'usage finds the page that uses the component', in_array( $user_page, SNN_Components::usage( $cid ), true ) );
ct( 'usage does not confuse ID 1x with 1', ! in_array( $user_page, SNN_Components::usage( (int) substr( (string) $cid, 0, -1 ) ?: 1 ), true ) );

/* ---------------- Capabilities ---------------- */
ct( 'admin can edit masters', SNN_Components::can_edit_masters() && current_user_can( 'edit_post', $cid ) );
$editor_id = wp_create_user( 'snn_ct_editor_' . wp_rand(), wp_generate_password(), 'ct' . wp_rand() . '@example.com' );
( new WP_User( $editor_id ) )->set_role( 'editor' );
wp_set_current_user( $editor_id );
ct( 'editor cannot edit masters (instance-only)', ! SNN_Components::can_edit_masters() && ! current_user_can( 'edit_post', $cid ) && ! current_user_can( 'edit_snn_components' ) );
ct( 'editor can still edit pages', current_user_can( 'edit_pages' ) );

/* ---------------- REST ---------------- */
$r = rest_do_request( new WP_REST_Request( 'GET', '/snn/v1/components' ) );
ct( 'REST list works for editors, canEditMasters false, no edit links', 200 === $r->get_status() && false === $r->get_data()['canEditMasters'] && '' === $r->get_data()['components'][0]['editLink'] );
$found = null;
foreach ( $r->get_data()['components'] as $c ) {
	if ( $c['id'] === $cid ) {
		$found = $c;
	}
}
ct( 'REST list: props with block names and master values', $found && 'snn/text' === $found['props'][0]['bindings'][0]['block'] && 'Starter' === $found['props'][0]['master'] );
$req = new WP_REST_Request( 'POST', '/snn/v1/component/resolve' );
$req->set_param( 'block', ct_inst( $cid ) );
ct( 'REST resolve (detach) refused for editors', 403 === rest_do_request( $req )->get_status() || 401 === rest_do_request( $req )->get_status() );
$req = new WP_REST_Request( 'GET', '/wp/v2/snn-components/' . $cid );
ct( 'REST master endpoint refused for editors', in_array( rest_do_request( $req )->get_status(), array( 401, 403 ), true ) );
wp_set_current_user( $admins[0]->ID );
$req = new WP_REST_Request( 'POST', '/snn/v1/component/preview' );
$req->set_body_params( array( 'componentId' => $sid, 'props' => array() ) );
$pv = rest_do_request( $req );
ct( 'REST preview: slots become editor mount points', 200 === $pv->get_status() && 2 === substr_count( $pv->get_data()['html'], 'data-snn-slot=' ) && false === strpos( $pv->get_data()['html'], 'Default body' ) );
$req = new WP_REST_Request( 'POST', '/snn/v1/component/preview' );
$req->set_body_params( array( 'componentId' => $cid, 'props' => array( 'p_title' => 'Live' ) ) );
ct( 'REST preview renders props', false !== strpos( rest_do_request( $req )->get_data()['html'], '>Live</h3>' ) );
$req = new WP_REST_Request( 'POST', '/snn/v1/component/resolve' );
$req->set_param( 'block', ct_inst( $cid, array( 'p_btn' => 'Hey' ) ) );
$rr = rest_do_request( $req );
ct( 'REST resolve for admins returns markup', 200 === $rr->get_status() && false !== strpos( $rr->get_data()['markup'], 'Hey' ) );
$req = new WP_REST_Request( 'POST', '/wp/v2/snn-components/' . $cid );
$req->set_body_params( array( 'meta' => array( SNN_Components::META_PROPS => '[{"id":"p_title","label":"T","bindings":[{"node":"n_titl0001","path":"content"}],"evil":"<x>"}]' ) ) );
rest_do_request( $req );
ct( 'props meta saved through REST is cleaned', false === strpos( get_post_meta( $cid, SNN_Components::META_PROPS, true ), 'evil' ) && 1 === count( SNN_Components::props( $cid ) ) );


/* ---------------- AI abilities ---------------- */
wp_set_current_user( $admins[0]->ID );
$ab_list = wp_get_ability( 'snn/list-components' );
$ab_make = wp_get_ability( 'snn/create-component' );
$ab_put  = wp_get_ability( 'snn/insert-component' );
ct( 'abilities registered: list, create, insert', $ab_list && $ab_make && $ab_put );
$made = $ab_make->execute( array(
	'title'   => 'Test AI Card',
	'content' => '<!-- wp:snn/div --><!-- wp:snn/text {"snnNodeId":"n_aiti0001","content":"AI title"} /--><!-- wp:snn/text {"content":"no id yet"} /--><!-- wp:snn/component-slot {"name":"more"} --><!-- wp:snn/text {"content":"AI default"} /--><!-- /wp:snn/component-slot --><!-- /wp:snn/div -->',
	'props'   => array( array( 'id' => 'p_t', 'label' => 'Title', 'bindings' => array( array( 'node' => 'n_aiti0001', 'path' => 'content' ), array( 'node' => 'n_gone0001', 'path' => 'content' ) ) ) ),
) );
ct( 'create-component: makes a master with props', ! is_wp_error( $made ) && $made['id'] > 0 && 1 === count( $made['component']['props'] ) );
$cleanup[] = is_wp_error( $made ) ? 0 : $made['id'];
ct( 'create-component: gives every SNN block a node ID (not the slot itself)', 4 === substr_count( get_post( $made['id'] )->post_content, 'snnNodeId' ) && ! preg_match( '/wp:snn\/component-slot \{[^}]*snnNodeId/', get_post( $made['id'] )->post_content ) );
ct( 'create-component: reports bindings to missing nodes', array( 'p_t → n_gone0001' ) === $made['missingBindings'] );
$tree_made = $ab_make->execute( array( 'title' => 'Test AI blocks', 'blocks' => array( 'block' => 'section', 'children' => array( array( 'block' => 'text', 'tag' => 'h2', 'text' => 'From blocks' ) ) ) ) );
$cleanup[] = is_wp_error( $tree_made ) ? 0 : $tree_made['id'];
ct( 'create-component: takes block objects', ! is_wp_error( $tree_made ) && false !== strpos( get_post( $tree_made['id'] )->post_content, '"content":"From blocks"' ) );
$bad_made = $ab_make->execute( array( 'title' => 'Test AI HTML', 'content' => '<section><h2>From HTML</h2></section>' ) );
$cleanup[] = is_wp_error( $bad_made ) ? 0 : $bad_made['id'];
ct( 'create-component: refuses HTML', is_wp_error( $bad_made ) );
$listed = $ab_list->execute( array() );
ct( 'list-components: returns the new component with props and slots', (bool) array_filter( $listed['components'], function ( $c ) use ( $made ) { return $c['id'] === $made['id'] && 'more' === $c['slots'][0]['name']; } ) );
$host = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Test AI host', 'post_content' => '<!-- wp:snn/text {"content":"Host"} /-->' ) );
$cleanup[] = $host;
$put = $ab_put->execute( array( 'post_id' => $host, 'component_id' => $made['id'], 'props' => array( 'p_t' => 'Inserted title', 'p_bad' => 1 ), 'slots' => array( 'more' => '<!-- wp:snn/text {"content":"AI fill"} /-->' ) ) );
ct( 'insert-component: drops unknown props and reports them', ! is_wp_error( $put ) && array( 'p_bad' ) === $put['dropped'] );
$host_html = ct_render( get_post( $host )->post_content );
ct( 'insert-component: the page renders the instance with props and slot fill', false !== strpos( $host_html, 'Inserted title' ) && false !== strpos( $host_html, 'AI fill' ) && false === strpos( $host_html, 'AI default' ) && false !== strpos( $host_html, 'Host' ) );
$put2 = $ab_put->execute( array( 'post_id' => $host, 'component_id' => $made['id'], 'position' => 'start' ) );
ct( 'insert-component: position start, missing slot gets the default content', 0 === strpos( get_post( $host )->post_content, '<!-- wp:snn/component' ) && false !== strpos( ct_render( get_post( $host )->post_content ), 'AI default' ) );
ct( 'insert-component: refuses an unknown component', is_wp_error( $ab_put->execute( array( 'post_id' => $host, 'component_id' => 999999 ) ) ) );
wp_set_current_user( $editor_id );
ct( 'create-component refused for editors', is_wp_error( $ab_make->execute( array( 'title' => 'x', 'content' => '<!-- wp:snn/text /-->' ) ) ) );
ct( 'list-components allowed for editors', ! is_wp_error( $ab_list->execute( array() ) ) );
wp_set_current_user( $admins[0]->ID );

/* ---------------- Usage (Used on) ---------------- */
wp_set_current_user( $admins[0]->ID );
$u_master = ct_master( 'Usage master', '<!-- wp:snn/text {"snnNodeId":"n_usag0001","content":"U"} /-->', array() );
$u_other  = ct_master( 'Usage other', '<!-- wp:snn/text {"content":"O"} /-->', array() );
$u_first  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Usage props first', 'post_content' => '<!-- wp:snn/component {"props":{"p_a":"x}y"},"componentId":' . $u_master . '} /-->' ) );
$u_second = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Usage id first', 'post_content' => '<!-- wp:snn/component {"componentId":' . $u_master . ',"props":{}} /-->' ) );
$u_nested = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Usage nested', 'post_content' => '<!-- wp:snn/container {"snnNodeId":"n_usag0002"} --><!-- wp:snn/component {"componentId":' . $u_master . ',"props":{}} /--><!-- /wp:snn/container -->' ) );
$u_prefix = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Usage prefix', 'post_content' => '<!-- wp:snn/component {"componentId":' . ( $u_master * 10 ) . ',"props":{}} /-->' ) );
$u_other_page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Usage other page', 'post_content' => '<!-- wp:snn/component {"componentId":' . $u_other . ',"props":{}} /-->' ) );
$cleanup = array_merge( $cleanup, array( $u_first, $u_second, $u_nested, $u_prefix, $u_other_page ) );
$used = SNN_Components::usage( $u_master );
ct( 'usage: counts an instance whose props are serialized before componentId', in_array( $u_first, $used, true ) );
ct( 'usage: counts an instance with componentId first', in_array( $u_second, $used, true ) );
ct( 'usage: counts an instance nested inside another block', in_array( $u_nested, $used, true ) );
ct( 'usage: ignores a different component whose ID starts with the same digits', ! in_array( $u_prefix, $used, true ) );
ct( 'usage: ignores instances of other components', ! in_array( $u_other_page, $used, true ) && ! in_array( $u_other_page, SNN_Components::usage( $u_master ), true ) );
ct( 'usage: exact count of pages using the master', 3 === count( array_intersect( $used, array( $u_first, $u_second, $u_nested ) ) ) );

/* ---------------- Cleanup ---------------- */
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $editor_id );
foreach ( $cleanup as $id ) {
	wp_delete_post( $id, true );
}

echo "\n" . $pass . ' passed, ' . $fail . " failed\n";
exit( $fail ? 1 : 0 );

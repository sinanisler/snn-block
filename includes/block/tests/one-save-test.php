<?php
/**
 * One Save: Global styles are a REST site setting (the editor's root/site entity) and page styles / page CSS are REST
 * post meta with revisions, so the block editor's own Save stores them. Run:
 * SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/one-save-test.php
 */
require getenv( 'SNN_WP_LOAD' ) ?: 'C:/laragon/www/snn-block/wp-load.php';

$pass = 0;
$fail = 0;
function snn_os_check( $ok, $what ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}

$backup_styles = get_option( SNN_Global_Styles::OPTION );
$backup_editor = get_option( SNN_Block_Editor_Settings::OPTION );
$post_id       = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'one-save-test' ) );

try {
	wp_set_current_user( 1 );
	$get  = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/settings' ) )->get_data();
	$v    = $get['snn_global_styles'] ?? null;
	snn_os_check( is_array( $v ) && ! empty( $v['colors'] ), 'GET /wp/v2/settings has snn_global_styles with the palette' );
	snn_os_check( isset( $v['editor']['disable_core_blocks'] ), 'the setting includes the editor switches' );
	snn_os_check( $v == SNN_Global_Styles::get_values(), 'the setting equals get_values()' );

	// Save through the settings route: cleaned like the modal's Save; fonts cannot be added; switches go to their option.
	$v['blocks']['site']['base_size'] = '16px';
	$v['colors'][0]['color']          = '#ABCDEF';
	$v['fonts'][]                     = array( 'slug' => 'evil', 'name' => 'Evil', 'faces' => array() );
	$v['editor']['enable_top_toolbar'] = false;
	$req = new WP_REST_Request( 'POST', '/wp/v2/settings' );
	$req->set_body_params( array( 'snn_global_styles' => $v ) );
	$res   = rest_do_request( $req );
	$after = SNN_Global_Styles::get_values();
	snn_os_check( 200 === $res->get_status(), 'POST /wp/v2/settings with snn_global_styles answers 200' );
	snn_os_check( '16px' === $after['blocks']['site']['base_size'], 'the base size is stored' );
	snn_os_check( '#abcdef' === $after['colors'][0]['color'], 'the colour is stored, cleaned to lower case' );
	snn_os_check( ! in_array( 'evil', array_column( $after['fonts'], 'slug' ), true ), 'a font cannot be added through the setting' );
	snn_os_check( false === SNN_Block_Editor_Settings::values()['enable_top_toolbar'], 'the editor switch reached its own option' );
	snn_os_check( false !== strpos( SNN_Global_Styles::site_css( $after ), '#abcdef' ), 'the front-end stylesheet has the new colour' );

	// Bad input is cleaned, not stored.
	$bad                                = $v;
	$bad['blocks']['site']['base_size'] = 'url(javascript:x)';
	$req = new WP_REST_Request( 'POST', '/wp/v2/settings' );
	$req->set_body_params( array( 'snn_global_styles' => $bad ) );
	rest_do_request( $req );
	snn_os_check( false === strpos( wp_json_encode( SNN_Global_Styles::get_values() ), 'javascript' ), 'a bad length is not stored' );

	// Page styles and page CSS: REST post meta, cleaned, with revisions.
	$req = new WP_REST_Request( 'POST', '/wp/v2/pages/' . $post_id );
	$req->set_body_params( array( 'meta' => array( '_snn_page_styles' => array( 'base_size' => '18px', 'color_text' => 'black', 'nope' => 'x' ), '_snn_page_css' => 'body{color:red}<script>x</script>' ) ) );
	$res  = rest_do_request( $req );
	$meta = get_post_meta( $post_id, '_snn_page_styles', true );
	snn_os_check( 200 === $res->get_status(), 'POST page meta answers 200' );
	snn_os_check( '18px' === ( $meta['base_size'] ?? '' ) && ! isset( $meta['nope'] ), 'page styles are stored and cleaned' );
	snn_os_check( false === stripos( get_post_meta( $post_id, '_snn_page_css', true ), '<script' ), 'page CSS is cleaned' );
	$keys = wp_post_revision_meta_keys( 'page' );
	snn_os_check( in_array( '_snn_page_styles', $keys, true ) && in_array( '_snn_page_css', $keys, true ), 'page styles and page CSS are kept in revisions and autosaves' );
	snn_os_check( '18px' === SNN_Global_Styles::root_size( $post_id ), 'the editor root size uses the page base size' );
	$live = SNN_Global_Styles::live( SNN_Global_Styles::get_values(), $post_id );
	snn_os_check( '18px' === $live['rootSize'] && false !== strpos( $live['pageCss'], 'font-size:18px' ), 'the live preview uses the page base size' );

	// Who may write.
	wp_set_current_user( 0 );
	$req = new WP_REST_Request( 'POST', '/wp/v2/settings' );
	$req->set_body_params( array( 'snn_global_styles' => $v ) );
	snn_os_check( in_array( rest_do_request( $req )->get_status(), array( 401, 403 ), true ), 'visitors cannot write the setting' );
	$editor = wp_insert_user( array( 'user_login' => 'snn-os-editor-' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
	wp_set_current_user( $editor );
	snn_os_check( in_array( rest_do_request( $req )->get_status(), array( 401, 403 ), true ), 'an editor (no manage_options) cannot write the setting' );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $editor );
} finally {
	wp_set_current_user( 1 );
	update_option( SNN_Global_Styles::OPTION, $backup_styles );
	update_option( SNN_Block_Editor_Settings::OPTION, $backup_editor );
	wp_delete_post( $post_id, true );
}
snn_os_check( get_option( SNN_Global_Styles::OPTION ) == $backup_styles, 'test left the stored values as it found them' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );

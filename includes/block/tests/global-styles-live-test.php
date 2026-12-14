<?php
/**
 * Global styles without a reload: live() builds what the editor shows from a set of values (saved or a draft),
 * and the preview route returns it without saving. Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/global-styles-live-test.php
 */
require getenv( 'SNN_WP_LOAD' ) ?: 'C:/laragon/www/snn-block/wp-load.php';

$pass = 0;
$fail = 0;
function snn_live_check( $ok, $what ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}

$saved = SNN_Global_Styles::get_values();
$live  = SNN_Global_Styles::live( $saved );
snn_live_check( $live['css'] === SNN_Global_Styles::site_css( $saved ), 'live css is the stylesheet the front end prints' );
snn_live_check( $live['breakpoints'] === SNN_Style::view_widths(), 'live breakpoints are the stored view widths' );
snn_live_check( is_array( $live['variables'] ) && $live['variables'] == SNN_Block_Editor_Assets::variables(), 'live variables are the V picker groups' );
snn_live_check( (string) ( $saved['blocks']['site']['base_size'] ?? '' ) === $live['rootSize'], 'live rootSize is the base size' );

// A draft: another base size and a recoloured palette entry, not saved.
$draft                                = $saved;
$draft['blocks']['site']['base_size'] = '19px';
$draft['colors'][0]['color']          = '#123456';
$before = get_option( SNN_Global_Styles::OPTION );
wp_set_current_user( 1 );
$request = new WP_REST_Request( 'POST', '/snn/v1/global-styles/preview' );
$request->set_body_params( array( 'values' => $draft ) );
$response = rest_do_request( $request );
$data     = $response->get_data();
snn_live_check( 200 === $response->get_status(), 'preview route answers 200 for an admin' );
snn_live_check( false !== strpos( $data['css'] ?? '', 'html{font-size:19px}' ), 'preview css has the draft base size' );
snn_live_check( false !== strpos( $data['css'] ?? '', '#123456' ), 'preview css has the draft colour' );
snn_live_check( get_option( SNN_Global_Styles::OPTION ) === $before, 'preview saves nothing' );

wp_set_current_user( 0 );
$response = rest_do_request( $request );
snn_live_check( in_array( $response->get_status(), array( 401, 403 ), true ), 'preview route is closed to visitors' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );

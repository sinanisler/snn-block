<?php
/**
 * Lifecycle of a master (features/components.php): the pages that show it are purged from the caches when it is saved,
 * leaves publish or is deleted, through the masters that hold it too; the page-cache plugins' cleaners and the LiteSpeed
 * action are called when present; the editor is told once when a used master leaves publish, and the page then shows nothing
 * from it; restoring it tells nobody; the trash confirmation counts come from the list.
 *
 * Run:
 *   SNN_WP_LOAD=/srv/projects/snn-block/wp-load.php php includes/block/tests/components-lifecycle-test.php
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

function ct_page( $title, $content ) {
	global $cleanup;
	$id        = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => wp_slash( $content ),
		)
	);
	$cleanup[] = $id;
	return $id;
}

function ct_render( $markup ) {
	SNN_Components::reset_request();
	return do_blocks( $markup );
}

function ct_inst( $id ) {
	return '<!-- wp:snn/component ' . wp_json_encode( array( 'componentId' => $id, 'props' => (object) array() ) ) . ' /-->';
}

// Stand-ins for the page-cache plugins' cleaners: they are called only when present, so the test defines them once.
$GLOBALS['snn_test_cleaned'] = array();
if ( ! function_exists( 'rocket_clean_post' ) ) {
	function rocket_clean_post( $post_id ) {
		$GLOBALS['snn_test_cleaned'][] = (int) $post_id;
	}
}
add_action(
	'litespeed_purge_single_post',
	function ( $post_id ) {
		$GLOBALS['snn_test_cleaned'][] = (int) $post_id;
	}
);

$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admins[0]->ID );
delete_user_meta( $admins[0]->ID, SNN_Components::NOTICE_META );

/* ---------------- Saving a master purges the pages that show it ---------------- */
$m    = ct_master( 'Life master', '<!-- wp:snn/text {"snnNodeId":"n_life0001","content":"Life text"} /-->', array() );
$page = ct_page( 'Life page', ct_inst( $m ) );

wp_cache_set( $page, 'stale', 'posts' );
wp_update_post( array( 'ID' => $m, 'post_content' => wp_slash( '<!-- wp:snn/text {"snnNodeId":"n_life0001","content":"Life text 2"} /-->' ) ) );
ct( 'saving a master purges the page that shows it from the object cache', false === wp_cache_get( $page, 'posts' ) );

$heard = null;
add_action(
	'snn_component_pages_changed',
	function ( $id, $pages ) use ( &$heard ) {
		$heard = array( $id, $pages );
	},
	10,
	2
);
wp_update_post( array( 'ID' => $m, 'post_content' => wp_slash( '<!-- wp:snn/text {"snnNodeId":"n_life0001","content":"Life text 3"} /-->' ) ) );
ct( 'the purge reports the master and the pages it purged', $heard && $m === $heard[0] && in_array( $page, $heard[1], true ), $heard );

/* ---------------- Through the masters that hold it ---------------- */
$holder      = ct_master( 'Life holder', '<!-- wp:snn/container {"snnNodeId":"n_hold0001"} -->' . ct_inst( $m ) . '<!-- /wp:snn/container -->', array() );
$holder_page = ct_page( 'Life holder page', ct_inst( $holder ) );
ct( 'the pages of a master that holds this one are affected too', in_array( $holder_page, SNN_Components::affected( $m ), true ) );
ct( 'a page that does not use the holder is not affected by it', ! in_array( $page, SNN_Components::affected( $holder ), true ) );
$other      = ct_master( 'Life other', '<!-- wp:snn/text {"content":"Other"} /-->', array() );
$other_page = ct_page( 'Life other page', ct_inst( $other ) );
ct( 'a master that is not used by a page is not in another master\'s pages', ! in_array( $other_page, SNN_Components::affected( $m ), true ) );

/* ---------------- Page-cache plugins and LiteSpeed ---------------- */
$GLOBALS['snn_test_cleaned'] = array();
SNN_Components::purge_pages( $m );
ct( 'the page-cache cleaner (WP Rocket) is called for each purged page', in_array( $page, $GLOBALS['snn_test_cleaned'], true ) && in_array( $holder_page, $GLOBALS['snn_test_cleaned'], true ) );
ct( 'the LiteSpeed purge action is fired for each purged page', in_array( $page, $GLOBALS['snn_test_cleaned'], true ) );

/* ---------------- Leaving publish: purged, and the editor is told once ---------------- */
wp_cache_set( $page, 'stale', 'posts' );
wp_trash_post( $m );
ct( 'trashing a used master purges its pages', false === wp_cache_get( $page, 'posts' ) );
$info = get_user_meta( $admins[0]->ID, SNN_Components::NOTICE_META, true );
ct( 'the editor is told when a used master is trashed', is_array( $info ) && $m === (int) $info['id'] && $info['count'] >= 1, $info );
ct( 'the trashed master shows nothing on the page that uses it', '' === trim( ct_render( ct_inst( $m ) ) ) );
ob_start();
SNN_Components::notice();
$out = ob_get_clean();
ct( 'the notice names the master and says what the pages show', false !== strpos( $out, 'Life master' ) && false !== strpos( $out, 'no longer published' ), $out );
ct( 'the notice is shown once', '' === get_user_meta( $admins[0]->ID, SNN_Components::NOTICE_META, true ) );

wp_untrash_post( $m );
wp_update_post( array( 'ID' => $m, 'post_status' => 'publish' ) );
ct( 'restoring a master (back to publish) tells nobody', '' === get_user_meta( $admins[0]->ID, SNN_Components::NOTICE_META, true ) );
ct( 'the restored master shows on the page again', false !== strpos( ct_render( ct_inst( $m ) ), 'Life text 3' ) );

$lonely = ct_master( 'Life lonely', '<!-- wp:snn/text {"content":"Lonely"} /-->', array() );
wp_update_post( array( 'ID' => $lonely, 'post_status' => 'draft' ) );
ct( 'a master that no page uses leaves publish without a notice', '' === get_user_meta( $admins[0]->ID, SNN_Components::NOTICE_META, true ) );

/* ---------------- Deleting a master purges the pages that use it ---------------- */
$gone      = ct_master( 'Life gone', '<!-- wp:snn/text {"content":"Gone"} /-->', array() );
$gone_page = ct_page( 'Life gone page', ct_inst( $gone ) );
wp_cache_set( $gone_page, 'stale', 'posts' );
wp_delete_post( $gone, true );
ct( 'deleting a master purges the pages that used it', false === wp_cache_get( $gone_page, 'posts' ) );

/* ---------------- The list counts the pages of each master (for the trash confirmation) ---------------- */
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
set_current_screen( 'edit-' . SNN_Components::POST_TYPE );
ob_start();
SNN_Components::column( 'snn_uses', $holder );
ob_end_clean();
ob_start();
SNN_Components::trash_guard_script();
$script = ob_get_clean();
ct( 'the trash confirmation knows how many pages use each master in the list', false !== strpos( $script, '"' . $holder . '":1' ), substr( $script, 0, 200 ) );
ct( 'the trash confirmation is printed on the component list', false !== strpos( $script, 'posts-filter' ) && false !== strpos( $script, 'a.submitdelete' ) );

/* ---------------- Cleanup ---------------- */
foreach ( $cleanup as $id ) {
	wp_delete_post( $id, true );
}
delete_user_meta( $admins[0]->ID, SNN_Components::NOTICE_META );

echo "\n" . $pass . ' passed, ' . $fail . " failed\n";
exit( $fail ? 1 : 0 );

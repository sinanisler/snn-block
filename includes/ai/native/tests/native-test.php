<?php
/**
 * Test of the native MCP tools (includes/ai/native): what an agent is told is true, what it sends is really stored, and
 * a mistake stores nothing. Works in-process as admin user 1, on its own page and classes, and cleans up.
 *
 *   SNN_WP_LOAD=/path/to/wp-load.php php includes/ai/native/tests/native-test.php
 *
 * Over real HTTP, with a whole site: .build/mcp-audit/native.py on the dev server.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit; // It works as an admin: never from the web.
}
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
if ( ! defined( 'ABSPATH' ) ) {
	require getenv( 'SNN_WP_LOAD' ) ?: dirname( __DIR__, 7 ) . '/wp-load.php';
}

$pass = 0;
$fail = 0;
function nt_ok( $ok, $what, $detail = '' ) {
	global $pass, $fail;
	$ok ? ++$pass : ++$fail;
	if ( ! $ok ) {
		echo 'FAIL ' . $what . ( '' === $detail ? '' : ' | ' . mb_substr( is_string( $detail ) ? $detail : (string) wp_json_encode( $detail ), 0, 500 ) ) . "\n";
	}
}
function nt_run( $name, array $input = array() ) {
	return wp_get_ability( $name )->execute( $input );
}
function nt_text( $r ) {
	return is_wp_error( $r ) ? $r->get_error_message() : (string) wp_json_encode( $r );
}
function nt_raw( $id ) {
	clean_post_cache( $id );
	return get_post( $id )->post_content;
}

wp_set_current_user( 1 );
$history        = SNN_Design_History::newest();
$classes_before = get_option( SNN_Global_Classes::OPTION );
$posts          = array();

try {
	/* What the agent is told is true. */
	$start = nt_run( 'snn/start-here' );
	nt_ok( ! is_wp_error( $start ), 'start-here answers', nt_text( $start ) );
	nt_ok( strlen( wp_json_encode( $start ) ) < 40000, 'start-here stays short' );
	$errors = array();
	$node   = $start['node'];
	unset( $node['classes'] );
	SNN_Native_Tree::to_blocks( $node, $errors );
	nt_ok( ! $errors, 'the example node of the guide is valid', $errors );
	foreach ( array_keys( snn_native_topics() ) as $topic ) {
		$t = nt_run( 'snn/get-block-schema', array( 'topic' => $topic ) );
		nt_ok( is_array( $t ), 'topic ' . $topic, nt_text( $t ) );
		if ( ! empty( $t['example'] ) ) {
			$errors  = array();
			$example = $t['example'];
			if ( ! isset( $example['block'] ) ) {
				$example = isset( $example['states'] ) ? array( 'block' => 'div' ) + $example : array( 'block' => 'div', 'set' => $example );
			}
			SNN_Native_Tree::to_blocks( $example, $errors );
			nt_ok( ! $errors, 'the example of ' . $topic . ' is valid', $errors );
		}
	}
	foreach ( SNN_Blocks::definitions() as $name => $def ) {
		$short = SNN_Native_Tree::short_name( $name );
		nt_ok( is_array( nt_run( 'snn/get-block-schema', array( 'block' => $short ) ) ), 'description of ' . $short );
		foreach ( $def['tags'] as $tag ) {
			$errors = array();
			SNN_Native_Tree::to_blocks( array( 'block' => $short, 'tag' => $tag ), $errors );
			nt_ok( ! $errors, $short . ' as ' . $tag, $errors );
		}
	}

	/* Every style setting takes a value of its kind and refuses nonsense. */
	$samples = array(
		'length' => '-4px', 'size' => '1.5rem', 'sizenone' => 'none', 'width' => 'auto', 'margin' => 'auto', 'lengthauto' => 'auto', 'lengthnormal' => 'normal', 'lineheight' => '1.5',
		'color' => 'var(--x)', 'opacity' => '80', 'percent' => '50', 'percentnumber' => '120', 'time' => '0.3s', 'ratio' => '16/9', 'url' => 'url("https://example.com/a.jpg")', 'columns' => 'repeat(auto-fit, minmax(240px, 1fr))',
		'template' => '1fr 2fr', 'areas' => '"a b" "c d"', 'family' => 'var(--font-x)', 'span' => '2', 'line' => '1', 'integer' => '10', 'order' => '-1', 'flexnumber' => '1', 'number' => '-45', 'onoff' => '1', 'flag' => '1',
		'ident' => 'main', 'clip' => 'circle(50%)', 'text' => 'center', 'fvs' => '"wght" 450', 'keywordlength' => 'cover',
		'stops' => array( array( 'color' => '#fff', 'stop' => '0' ), array( 'color' => '#000', 'stop' => '100' ) ), 'layers' => array(),
	);
	foreach ( SNN_Style_Props::TABLE as $key => $row ) {
		if ( 'gridDense' === $key ) {
			continue;
		}
		$value = 'keyword' === $row[1] ? $row[2][0] : ( $samples[ $row[1] ] ?? null );
		nt_ok( null !== $value, 'a sample for the kind ' . $row[1] . ' (' . $key . ')' );
		$errors = SNN_Native_Check::style_errors( SNN_Native_Check::style_values( array( $key => $value ) ), 'x' );
		nt_ok( ! $errors, $key . ' takes ' . wp_json_encode( $value ), $errors );
		nt_ok( (bool) SNN_Native_Check::style_errors( array( $key => '}<x' ), 'x' ), $key . ' refuses nonsense' );
	}
	nt_ok( array( 'paddingTop' => '1px', 'paddingRight' => 'calc(1px + 2px)', 'paddingBottom' => '1px', 'paddingLeft' => 'calc(1px + 2px)' ) === SNN_Native_Check::style_values( array( 'padding' => '1px calc(1px + 2px)' ) ), 'padding may be short' );

	/* Classes. */
	$r = nt_run( 'snn/save-classes', array( 'classes' => array( array( 'name' => 'nt-card', 'set' => array( 'padding' => '10px', 'color' => '#111' ), 'mobile' => array( 'padding' => '5px' ), 'hover' => array( 'color' => '#222' ), 'css' => '%root% a{color:red}' ) ) ) );
	nt_ok( ! is_wp_error( $r ), 'a class is made', nt_text( $r ) );
	nt_run( 'snn/save-classes', array( 'classes' => array( array( 'name' => 'nt-card', 'set' => array( 'color' => null, 'gap' => '8px' ) ) ) ) );
	$c = nt_run( 'snn/get-classes', array( 'names' => array( 'nt-card' ) ) )['classes'][0];
	nt_ok( ! isset( $c['set']['color'] ) && '8px' === $c['set']['gap'] && '10px' === $c['set']['paddingTop'] && '5px' === $c['views']['mobile']['paddingTop'] && '#222' === $c['states']['hover']['base']['color'], 'only what is sent changes; null removes', $c );
	$store = SNN_Global_Classes::get();
	nt_ok( is_wp_error( nt_run( 'snn/save-classes', array( 'classes' => array( array( 'name' => 'nt-ok', 'set' => array( 'gap' => '1px' ) ), array( 'name' => 'nt-bad', 'set' => array( 'gap' => 'wide' ) ) ) ) ) ) && SNN_Global_Classes::get() === $store, 'one wrong class: none is saved' );

	/* A page. Quotes, umlauts, backslashes, script-like text and dynamic tags arrive as they were sent. */
	$text = 'Köln "real" & \\ back <em>slash</em> \u0022 {post_title}';
	$r    = nt_run( 'snn/build-page', array( 'title' => 'NT "page" \\ x', 'blocks' => array(
		array( 'block' => 'section', 'id' => 'nt-a', 'classes' => array( 'nt-card' ), 'children' => array(
			array( 'block' => 'text', 'id' => 'nt-t', 'tag' => 'h1', 'text' => $text, 'tablet' => array( 'fontSize' => '30px' ) ),
			array( 'block' => 'button', 'id' => 'nt-b', 'text' => 'Go', 'set' => array( 'linkUrl' => '#nt-a', 'icon' => array( 'library' => 'fontawesome-solid', 'name' => 'fa-star' ) ) ),
		) ),
		array( 'block' => 'code', 'id' => 'nt-c', 'set' => array( 'code' => '<form><input name="a"></form>', 'jsCode' => 'if(a<b&&c){x="\\n"}' ) ),
	) ) );
	nt_ok( ! is_wp_error( $r ) && $r['saved'], 'a page is built', nt_text( $r ) );
	$id      = $r['post_id'];
	$posts[] = $id;
	$b       = parse_blocks( nt_raw( $id ) );
	nt_ok( $text === $b[0]['innerBlocks'][0]['attrs']['content'], 'the text is stored as sent', $b[0]['innerBlocks'][0]['attrs']['content'] );
	nt_ok( 'if(a<b&&c){x="\\n"}' === $b[1]['attrs']['jsCode'], 'the code is stored as sent', $b[1]['attrs']['jsCode'] );
	nt_ok( 'draft' === $r['status'], 'a new page is a draft' );
	nt_ok( $r['digest'] === SNN_Native_Page::digest( nt_raw( $id ) ), 'the digest is of the stored content' );

	/* Every operation really changes the stored page. */
	$ops = array(
		'set'          => array( array( 'op' => 'set', 'target' => 'nt-t', 'text' => 'New', 'mobile' => array( 'fontSize' => '20px' ) ) ),
		'insert'       => array( array( 'op' => 'insert', 'into' => 'nt-a', 'position' => 'start', 'blocks' => array( 'block' => 'div', 'id' => 'nt-d' ) ) ),
		'move'         => array( array( 'op' => 'move', 'target' => 'nt-b', 'into' => 'nt-d' ) ),
		'duplicate'    => array( array( 'op' => 'duplicate', 'target' => 'nt-a' ) ),
		'replace_text' => array( array( 'op' => 'replace_text', 'find' => 'New', 'replace' => 'Newer' ) ),
		'wrap'         => array( array( 'op' => 'wrap', 'targets' => array( 'nt-t' ), 'with' => array( 'block' => 'div', 'id' => 'nt-w' ) ) ),
		'unwrap'       => array( array( 'op' => 'unwrap', 'target' => 'nt-w' ) ),
		'replace'      => array( array( 'op' => 'replace', 'target' => 'nt-t', 'blocks' => array( 'block' => 'text', 'text' => 'Other' ) ) ),
		'delete'       => array( array( 'op' => 'delete', 'target' => 'nt-b' ) ),
	);
	nt_ok( array() === array_diff( SNN_Native_Page::OPS, array_keys( $ops ) ), 'every operation is tested' );
	$undo = 0;
	foreach ( $ops as $name => $op ) {
		$old = nt_raw( $id );
		$dry = nt_run( 'snn/edit-page', array( 'post_id' => $id, 'operations' => $op, 'dry_run' => true ) );
		nt_ok( ! is_wp_error( $dry ) && nt_raw( $id ) === $old, $name . ': a dry run saves nothing', nt_text( $dry ) );
		$r = nt_run( 'snn/edit-page', array( 'post_id' => $id, 'operations' => $op ) );
		nt_ok( ! is_wp_error( $r ) && true === ( $r['saved'] ?? false ) && nt_raw( $id ) !== $old, $name . ': the stored page changed', nt_text( $r ) );
		if ( 'set' === $name ) {
			$undo = array( $r['undo_revision'], $old );
		}
	}
	nt_ok( false !== strpos( nt_raw( $id ), '"htmlId":"nt-t"' ), 'replace keeps the id' );
	$old = nt_raw( $id );
	$r   = nt_run( 'snn/edit-page', array( 'post_id' => $id, 'operations' => array( array( 'op' => 'delete', 'target' => 'nt-a' ), array( 'op' => 'set', 'target' => 'gone', 'set' => array( 'gap' => '1px' ) ) ) ) );
	nt_ok( is_wp_error( $r ) && nt_raw( $id ) === $old, 'one failing operation: nothing is saved' );
	$r = nt_run( 'snn/edit-page', array( 'post_id' => $id, 'operations' => array( array( 'op' => 'set', 'target' => 'nt-a', 'set' => array( 'snnNodeId' => null ) ) ) ) );
	nt_ok( ! is_wp_error( $r ) && false === $r['saved'], 'a change that changes nothing does not claim to have saved', nt_text( $r ) );
	$r = nt_run( 'snn/undo-page', array( 'post_id' => $id, 'revision' => $undo[0] ) );
	nt_ok( ! is_wp_error( $r ) && nt_raw( $id ) === $undo[1], 'undo brings the page back exactly', nt_text( $r ) );

	/* Reading and writing back changes nothing. */
	$full = nt_run( 'snn/get-page', array( 'post_id' => $id, 'full' => true ) );
	nt_run( 'snn/build-page', array( 'post_id' => $id, 'blocks' => $full['blocks'] ) );
	$again = nt_run( 'snn/get-page', array( 'post_id' => $id, 'full' => true ) );
	nt_ok( wp_json_encode( $full['blocks'] ) === wp_json_encode( $again['blocks'] ), 'a page read and written back is the same' );

	/* Mistakes. */
	$bad = array(
		'an unknown block'            => array( array( 'block' => 'slidr' ), 'unknown block' ),
		'an unknown setting'          => array( array( 'block' => 'div', 'set' => array( 'colour' => 'red' ) ), 'colour' ),
		'a setting outside set'       => array( array( 'block' => 'div', 'gap' => '1px' ), 'Put it in "set"' ),
		'a wrong tag'                 => array( array( 'block' => 'text', 'tag' => 'script' ), 'not a tag' ),
		'a wrong screen'              => array( array( 'block' => 'div', 'views' => array( 'watch' => array( 'gap' => '1px' ) ) ), 'watch' ),
		'a wrong value on a screen'   => array( array( 'block' => 'div', 'mobile' => array( 'gap' => 'x y z' ) ), 'mobile.gap' ),
		'a wrong value in hover'      => array( array( 'block' => 'div', 'hover' => array( 'color' => 'nope(' ) ), 'hover' ),
		'a wrong state'               => array( array( 'block' => 'div', 'states' => array( 'hovr' => array( 'color' => 'red' ) ) ), 'hovr' ),
		'a wrong condition'           => array( array( 'block' => 'div', 'set' => array( 'conditions' => array( array( array( 'key' => 'moon', 'compare' => '==', 'value' => 'full' ) ) ) ) ), 'conditions' ),
		'a wrong interaction'         => array( array( 'block' => 'div', 'set' => array( 'interactions' => array( array( 'trigger' => 'click', 'action' => 'explode' ) ) ) ), 'interactions' ),
		'a wrong query'               => array( array( 'block' => 'div', 'set' => array( 'query' => array( 'postType' => 'nothing-here' ) ) ), 'postType' ),
		'an event attribute'          => array( array( 'block' => 'div', 'set' => array( 'customAttributes' => array( array( 'name' => 'onclick', 'value' => 'x' ) ) ) ), 'customAttributes' ),
		'children in a text'          => array( array( 'block' => 'text', 'children' => array( array( 'block' => 'div' ) ) ), 'holds no other blocks' ),
		'an id used twice'            => array( array( array( 'block' => 'div', 'id' => 'same' ), array( 'block' => 'div', 'id' => 'same' ) ), 'used twice' ),
		'an unknown class'            => array( array( 'block' => 'div', 'classes' => array( 'nt-nope' ) ), 'nt-nope' ),
		'HTML'                        => array( '<div>x</div>', 'not HTML' ),
		'a WordPress block with HTML' => array( array( 'block' => 'core/paragraph', 'set' => array( 'content' => 'x' ) ), 'keeps its own HTML' ),
	);
	$count = wp_count_posts( 'page' );
	foreach ( $bad as $what => $case ) {
		$r = nt_run( 'snn/build-page', array( 'title' => 'NT bad', 'blocks' => $case[0] ) );
		nt_ok( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), $case[1] ), $what . ' is refused and named', nt_text( $r ) );
		if ( ! is_wp_error( $r ) && ! empty( $r['post_id'] ) ) {
			$posts[] = $r['post_id'];
		}
	}
	wp_cache_flush();
	nt_ok( wp_count_posts( 'page' ) == $count, 'and no page was made' ); // phpcs:ignore Universal.Operators.StrictComparisons

	/* Protection. */
	update_post_meta( $id, '_edit_lock', time() . ':1' );
	$old = nt_raw( $id );
	nt_ok( is_wp_error( nt_run( 'snn/edit-page', array( 'post_id' => $id, 'operations' => array( array( 'op' => 'delete', 'target' => 'nt-c' ) ) ) ) ) && nt_raw( $id ) === $old, 'a page open in the editor is not written' );
	delete_post_meta( $id, '_edit_lock' );
	wp_set_current_user( 0 );
	nt_ok( is_wp_error( nt_run( 'snn/get-page', array( 'post_id' => $id ) ) ), 'nobody without rights reads a draft' );
	wp_set_current_user( 1 );

	/* Found by building a real site (24 Dec 2026). */
	$fluid = function ( $f ) {
		return nt_run( 'snn/update-global-styles', array( 'fluid' => array( 'typography.headings.h1' => $f ) ) );
	};
	$styles = get_option( SNN_Global_Styles::OPTION );
	$r      = $fluid( array( 'min' => '2.5rem', 'max' => '4rem', 'minVp' => 390, 'maxVp' => 1280 ) );
	nt_ok( is_wp_error( $r ) && false !== strpos( nt_text( $r ), 'numbers in px' ), 'a fluid size in rem is an error, not dropped', nt_text( $r ) );
	$r = $fluid( array( 'min' => '40px', 'max' => 68, 'minVp' => '390', 'maxVp' => 1280 ) );
	nt_ok( ! is_wp_error( $r ) && 0 === strpos( $r['values']['typography']['headings']['h1'], 'clamp(40px' ), 'px text is taken as a number', nt_text( $r ) );
	nt_ok( is_wp_error( nt_run( 'snn/update-global-styles', array( 'set_variables' => array( array( 'name' => 'nt-f', 'fluid' => array( 'min' => '1rem', 'max' => '2rem', 'minVp' => 390, 'maxVp' => 1280 ) ) ) ) ) ), 'the same for a variable' );
	false === $styles ? delete_option( SNN_Global_Styles::OPTION ) : update_option( SNN_Global_Styles::OPTION, $styles );

	$errors = array();
	$icon   = array( 'library' => 'ionicons', 'name' => 'ion-md-menu' );
	$made   = SNN_Native_Tree::to_blocks( array( array( 'block' => 'button', 'text' => 'A', 'set' => array( 'icon' => $icon ) ), array( 'block' => 'button', 'text' => 'B', 'set' => array( 'icon' => $icon, 'alignItems' => 'flex-end' ) ), array( 'block' => 'button', 'text' => 'C' ) ), $errors );
	nt_ok( 'center' === $made[0]['attrs']['alignItems'] && ! empty( $made[0]['attrs']['iconGap'] ), 'an icon is centred beside the text of a new button' );
	nt_ok( 'flex-end' === $made[1]['attrs']['alignItems'] && ! isset( $made[2]['attrs']['alignItems'] ), 'unless it says otherwise, or has no icon' );
	$errors = array();
	SNN_Native_Tree::to_blocks( array( 'block' => 'button', 'tag' => 'button', 'text' => 'A', 'set' => array( 'interactions' => array( array( 'trigger' => 'click', 'action' => 'toggle', 'target' => 'x', 'state' => 'expanded' ) ) ) ), $errors );
	nt_ok( 1 === count( $errors ) && false !== strpos( $errors[0], 'toggleClass' ), 'a state on the wrong action says where it belongs', $errors );
	nt_ok( home_url( '/about/' ) === SNN_Dynamic_Data::render( '{site_url}/about/', array(), 'url' ) && home_url( '/' ) === SNN_Dynamic_Data::render( '{site_url}/', array(), 'plain' ) && home_url( '/x' ) === SNN_Dynamic_Data::render( '{site_url}x', array(), 'url' ), 'a link after {site_url} has one slash' );

	$site  = array();
	foreach ( array( 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts', 'site_icon' ) as $o ) {
		$site[ $o ] = get_option( $o );
	}
	$a = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'NT start' ) );
	$b = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'NT blog' ) );
	$c = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'NT draft' ) );
	array_push( $posts, $a, $b, $c );
	$r = nt_run( 'snn/update-site-settings', array( 'title' => 'NT "Site"', 'tagline' => 'Two & three', 'front_page' => $a, 'posts_page' => $b ) );
	nt_ok( ! is_wp_error( $r ) && $r['saved'] && 'page' === get_option( 'show_on_front' ) && $a === $r['settings']['front_page'] && $b === $r['settings']['posts_page'] && isset( $r['before']['title'] ), 'start page, blog page and name are set, with the values before', nt_text( $r ) );
	nt_ok( nt_run( 'snn/start-here' )['site']['front_page'] === $a, 'start-here shows the start page' );
	foreach ( array( array( 'front_page' => $c ), array( 'front_page' => $b ), array( 'front_page' => 99999999 ), array( 'site_icon' => $a ), array( 'title' => ' ' ), array() ) as $bad ) {
		nt_ok( is_wp_error( nt_run( 'snn/update-site-settings', $bad ) ), 'refused: ' . wp_json_encode( $bad ) );
	}
	$r = nt_run( 'snn/update-site-settings', array( 'front_page' => 0 ) );
	nt_ok( ! is_wp_error( $r ) && 'posts' === get_option( 'show_on_front' ) && 0 === $r['settings']['posts_page'], 'and back to the posts', nt_text( $r ) );
	foreach ( $site as $o => $v ) {
		false === $v ? delete_option( $o ) : update_option( $o, $v );
	}
	wp_set_current_user( 0 );
	nt_ok( is_wp_error( nt_run( 'snn/update-site-settings', array( 'title' => 'x' ) ) ), 'only for admins' );
	wp_set_current_user( 1 );

	/* What MCP is offered. */
	foreach ( array( 'snn/edit-block-content', 'snn/generate-block-pattern' ) as $name ) {
		nt_ok( empty( wp_get_ability( $name )->get_meta()['mcp']['public'] ), $name . ' is not offered over MCP: it saves nothing there' );
	}
	$GLOBALS['snn_mcp_request'] = true;
	nt_ok( is_wp_error( nt_run( 'snn/create-post', array( 'title' => 'NT', 'content' => '<h2>Hi</h2>' ) ) ), 'create-post refuses HTML over MCP' );
	$r = nt_run( 'snn/create-post', array( 'title' => 'NT markup', 'content' => $old ) );
	unset( $GLOBALS['snn_mcp_request'] );
	nt_ok( ! is_wp_error( $r ) && nt_raw( $r['id'] ) === $old, 'create-post keeps block markup as sent', nt_text( $r ) );
	if ( ! is_wp_error( $r ) ) {
		$posts[] = $r['id'];
		nt_run( 'snn/update-post', array( 'post_id' => $r['id'], 'content' => $old ) );
		nt_ok( nt_raw( $r['id'] ) === $old, 'update-post too' );
	}
} finally {
	foreach ( array_unique( $posts ) as $id ) {
		wp_delete_post( $id, true );
	}
	false === $classes_before ? delete_option( SNN_Global_Classes::OPTION ) : update_option( SNN_Global_Classes::OPTION, $classes_before );
	SNN_Design_History::forget_after( $history );
}

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );

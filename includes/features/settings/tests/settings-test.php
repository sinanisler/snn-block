<?php
/**
 * The settings registry: every area, assistants (MCP), history and restore, export and import, and what must never leave.
 *   SNN_WP_LOAD=/path/to/wp-load.php php includes/features/settings/tests/settings-test.php
 * Only on a scratch site (its folder ends with -temp): it changes every setting.
 */

define( 'WP_ADMIN', true );
require getenv( 'SNN_WP_LOAD' ) ? getenv( 'SNN_WP_LOAD' ) : dirname( __DIR__, 7 ) . '/wp-load.php';
if ( ! preg_match( '#-temp/?$#', ABSPATH ) ) {
	exit( "Scratch sites only.\n" );
}
require_once ABSPATH . 'wp-admin/includes/admin.php';
$pass = 0;
$fail = 0;
$ok   = function ( $label, $good, $got = null ) use ( &$pass, &$fail ) {
	$good ? ++$pass : ++$fail;
	echo ( $good ? 'PASS ' : 'FAIL ' ) . $label . ( $good || null === $got ? '' : '  ' . mb_substr( (string) wp_json_encode( $got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0, 700 ) ) . "\n";
};
$S    = 'SNN_Settings';
$H    = 'SNN_Settings_History';
$mcp  = function ( $name, $in = array() ) {
	$r = wp_get_ability( $name )->execute( $in );
	return is_wp_error( $r ) ? 'ERR ' . $r->get_error_message() : $r;
};
$set  = fn( $area, $settings, $more = array() ) => $mcp( 'snn/save-settings', array( 'area' => $area, 'settings' => $settings ) + $more );
$has  = fn( $got, $text ) => is_string( $got ) && str_contains( $got, $text );
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );
get_role( 'administrator' )->add_cap( 'manage_snn_roles' );
wp_get_current_user()->get_role_caps();
foreach ( SNN_Redirects::all() as $r ) {
	SNN_Redirects::delete( $r['id'] );
}
foreach ( snn_snippets_get_modern_posts() as $p ) {
	snn_snippets_delete( $p->ID );
}
remove_role( 'shop_helper' );
post_type_exists( 'trip' ) && unregister_post_type( 'trip' );
// Start from the standard settings, whatever ran here before.
foreach ( $S::all() as $a ) {
	foreach ( $a['options'] as $name ) {
		str_ends_with( $name, 'user_roles' ) || delete_option( $name );
	}
}
foreach ( array( 'snn_openrouter_api_key', 'snn_custom_api_key', 'snn_pixabay_api_key', 'snn_custom_post_types', 'snn_taxonomies', 'snn_field_groups', 'snn_settings_history_version' ) as $name ) {
	delete_option( $name );
}
$H::record_all();
$GLOBALS['wpdb']->query( "DROP TABLE IF EXISTS {$GLOBALS['wpdb']->prefix}snn_settings_history" );
delete_option( 'snn_settings_history_version' );
SNN_Admin_Design::save( SNN_Admin_Design::defaults() );
$H::record_all();

echo "# Every area\n";
$ids = array_keys( $S::all() );
$ok( '22 areas', 22 === count( $ids ), $ids );
foreach ( $ids as $id ) {
	$s = $S::load( $id );
	$p = $S::plan( $id, $s );
	$ok( "$id: its own state is valid and changes nothing", ! is_wp_error( $p ) && ! $p['changes'], is_wp_error( $p ) ? $p->get_error_message() : $p['changes'] );
	$ok( "$id: storing it changes nothing", ! is_wp_error( $S::store( $id, $s ) ) && ! $S::diff( $id, $s, $S::load( $id ) ), $S::diff( $id, $s, $S::load( $id ) ) );
}

echo "# A change in every area, over MCP, and back\n";
$try = array(
	'admin-design'  => array( array( 'brand' => array( 'name' => 'Bakery', 'menu' => '#112233' ), 'menu' => array( 'size' => array( 'w' => 200 ) ), 'title' => 'Shop Settings' ), fn() => 'Bakery' === SNN_Admin_Design::get( 'brand' )['name'] && 200.0 === (float) SNN_Admin_Design::get( 'menu' )['size']['w'] && 'Shop Settings' === get_option( 'snn_menu_title' ) ),
	'editing'       => array( array( 'revisions_limit' => 7, 'enable_draft_revision' => true, 'comments_only_logged_in' => true ), fn() => 7 === (int) get_option( 'snn_other_settings' )['revisions_limit'] && 1 === (int) get_option( 'comment_registration' ) ),
	'security'      => array( array( 'disable_xmlrpc' => true, 'hide_user_names' => true, 'max_login_attempts' => 4, 'disabled_rest_endpoints' => array( '/wp/v2/users' ) ), fn() => snn_security_on( 'disable_xmlrpc' ) && 4 === SNN_Login_Limit::tries() ),
	'seo'           => array( array( 'enabled' => true, 'types' => array( 'post' => array( 'title' => '{the_title} | X' ) ), 'business' => array( 'city' => 'Berlin' ) ), fn() => '{the_title} | X' === SNN_SEO_Settings::type( 'post' )['title'] && 'Berlin' === SNN_SEO_Settings::get( 'business' )['city'] ),
	'mail'          => array( array( 'keep' => 50, 'template' => array( 'enabled' => true, 'link_color' => '#ff0000' ) ), fn() => 50 === SNN_Mail_Settings::get( 'keep' ) && '#ff0000' === SNN_Mail_Template::get()['link_color'] ),
	'cookies'       => array( array( 'on' => true, 'yes' => 6, 'texts' => array( 'title' => 'Cookies?' ), 'services' => array( array( 'ready' => array_key_first( SNN_Cookie_Services::all() ) ) ) ), fn() => SNN_Cookie_Settings::get()['on'] && 1 === count( SNN_Cookie_Settings::get()['services'] ) ),
	'accessibility' => array( array( 'enqueue_accessibility' => true, 'btn_alignment' => 'left' ), fn() => 'left' === get_option( 'snn_accessibility_settings' )['btn_alignment'] ),
	'interactions'  => array( array( 'enable_lenis' => true, 'page_transition_type' => 'fade' ), fn() => 'fade' === snn_get_interactions_settings()['page_transition_type'] ),
	'media'         => array( array( 'extra_formats' => array( 'svg', 'fonts' ), 'media_categories' => true ), fn() => isset( snn_media_extra_mimes()['svg'], snn_media_extra_mimes()['woff2'] ) ),
	'block-editor'  => array( array( 'enable_top_toolbar' => true, 'disabled_blocks' => array( 'core/verse' ) ), fn() => ! in_array( 'core/verse', (array) snn_disable_selected_blocks( true, null ), true ) ),
	'translation'   => array( array( 'enabled' => true, 'languages' => array( 'fr', 'de' ) ), fn() => array( 'de', 'fr' ) === array_keys( SNN_TR_Languages::targets() ) ),
	'static-deploy' => array( array( 'destination_type' => 'offline', 'batch_pages' => 20 ), fn() => 'offline' === SNN_Static_Deploy_Options::get( 'destination_type' ) ),
	'ai'            => array( array( 'enabled' => true, 'temperature' => '0.3', 'presets' => array( array( 'name' => 'Short', 'prompt' => 'Shorten it' ) ) ), fn() => '0.3' === get_option( 'snn_ai_temperature' ) && 'yes' === get_option( 'snn_ai_enabled' ) ),
	'ai-agent'      => array( array( 'max_history' => 30, 'disabled_abilities' => array( 'snn/get-users' ) ), fn() => 30 === (int) get_option( 'snn_ai_agent_max_history' ) ),
	'activity-logs' => array( array( 'days' => 3000, 'types' => array( 'user_login', 'post_deleted' ) ), fn() => snn_is_log_type_enabled( 'post_deleted' ) && ! snn_is_log_type_enabled( 'failed_login' ) ),
	'search-logs'   => array( array( 'on' => true, 'leads' => array( 'hours' => '/contact/' ) ), fn() => SNN_Searches::on() ),
	'redirects'     => array( array( 'mail' => true, 'rules' => array( '/Old-Page/' => array( 'to' => '/new/' ), '/gone' => array( 'code' => 410 ), '/a/*' => array( 'to' => '/b/', 'code' => 302 ) ) ), fn() => 3 === count( SNN_Redirects::all() ) && SNN_Redirects::settings()['mail'] ),
	'roles'         => array( array( 'roles' => array( 'shop_helper' => array( 'name' => 'Shop helper', 'caps' => array( 'edit_posts' ), 'only_pages' => array( 5 ) ) ) ), fn() => get_role( 'shop_helper' )->has_cap( 'read' ) && array( 5 ) === snn_get_all_page_restrictions()['shop_helper'] ),
	'snippets'      => array( array( 'snippets' => array( 'new-1' => array( 'title' => 'Red', 'type' => 'css', 'location' => 'site_head', 'code' => 'a{content:"\\201C"}', 'on' => false ) ) ), fn() => 'a{content:"\\201C"}' === snn_snippets_get_modern_posts()[0]->post_content ),
);
foreach ( $try as $id => list( $patch, $check ) ) {
	$before = $S::load( $id );
	$dry    = $set( $id, $patch, array( 'dry_run' => true ) );
	$ok( "$id: dry run says what would change", is_array( $dry ) && false === $dry['saved'] && $dry['changes'] && $S::load( $id ) === $before, $dry );
	$got = $set( $id, $patch );
	if ( $has( $got, 'accept_warnings' ) ) {
		$ok( "$id: a warning stops it", $S::load( $id ) === $before );
		$got = $set( $id, $patch, array( 'accept_warnings' => true ) );
	}
	$ok( "$id: saved", is_array( $got ) && $got['saved'] && $got['undo_version'] > 0 && $check(), $got );
	$after = $S::load( $id );
	$again = in_array( $id, array( 'snippets', 'cookies' ), true ) ? null : $set( $id, $patch ); // Those two make a new row each time.
	$ok( "$id: the same once more is no change", null === $again || ( is_array( $again ) && ! $again['saved'] ), $again );
	if ( 'snippets' !== $id && 'cookies' !== $id ) {
		$list = $mcp( 'snn/settings-history', array( 'area' => $id, 'limit' => 2 ) );
		$ok( "$id: in the history", is_array( $list ) && $list['versions'][0]['changes'] === $got['changes'], $list );
	}
	if ( is_array( $got ) ) {
		$back = $mcp( 'snn/restore-settings', array( 'area' => $id, 'version' => $got['undo_version'], 'accept_warnings' => true ) );
		$now  = $S::load( $id );
		$ok( "$id: undone", is_array( $back ) && ! $S::diff( $id, $before, $now ), $S::diff( $id, $before, $now ) ?: $back );
		if ( is_array( $back ) && 'cookies' !== $id ) {
			$mcp( 'snn/restore-settings', array( 'area' => $id, 'version' => $back['undo_version'], 'accept_warnings' => true ) );
			$ok( "$id: and the undo undone", ! $S::diff( $id, $after, $S::load( $id ) ), $S::diff( $id, $after, $S::load( $id ) ) );
		}
	}
}

echo "# Mistakes save nothing\n";
$before = $S::load( 'security' );
$got    = $set( 'security', array( 'disable_xmlrcp' => true, 'max_login_attempts' => 9 ) );
$ok( 'an unknown setting is named', $has( $got, 'disable_xmlrcp: there is no such setting' ) && $S::load( 'security' ) === $before, $got );
$ok( 'a wrong value is named', $has( $set( 'security', array( 'max_login_attempts' => 500 ) ), 'max_login_attempts' ) );
$ok( 'a wrong choice is named', $has( $set( 'interactions', array( 'page_transition_type' => 'boom' ) ), 'page_transition_type' ) );
$ok( 'an address WordPress uses is refused', $has( $set( 'security', array( 'enable_custom_login_url' => true, 'custom_login_slug' => 'admin' ) ), 'custom_login_slug' ) );
$ok( 'an unknown area', $has( $set( 'nope', array( 'a' => 1 ) ), 'Unknown area' ) );
$ok( 'a circle of redirects is refused, and the good half goes back', $has( $set( 'redirects', array( 'rules' => array( '/x' => array( 'to' => '/y' ), '/new' => array( 'to' => '/old-page' ) ) ) ), 'circle' ) && ! isset( $S::load( 'redirects' )['rules']['/x'] ), $S::load( 'redirects' ) );
$ok( 'a redirect without a target', $has( $set( 'redirects', array( 'rules' => array( '/x' => array( 'code' => 301 ) ) ) ), 'rules./x.to' ) );
$got = $set( 'redirects', array( 'rules' => array( '/gone' => null ) ) );
$ok( 'null removes one rule and leaves the others', is_array( $got ) && array( '/a/*', '/old-page' ) === array_keys( $S::load( 'redirects' )['rules'] ), array( $got, $S::load( 'redirects' ) ) );
$hits = SNN_Redirects::all()[0]['id'];
update_post_meta( $hits, 'redirect_clicks', 12 );
SNN_Redirects::flush();
$H::record_all();
$ok( 'a visitor who follows a redirect makes no version', 0 === $H::record( 'redirects' ) );
$got = $mcp( 'snn/get-settings', array( 'area' => 'redirects', 'find' => 'old-page' ) );
$ok( 'find narrows the rows', is_array( $got ) && 1 === count( (array) $got['settings']->rules ), $got );

echo "# The page itself makes versions too\n";
$n = count( $H::versions( 'security' ) );
update_option( 'snn_security_options', array( 'remove_rss' => '1' ) + get_option( 'snn_security_options' ) );
$H::record_all();
$v = $H::versions( 'security' );
$ok( 'a save past MCP', count( $v ) === $n + 1 && 'remove_rss' === $v[0]['changes'][0]['path'], $v[0] );
SNN_Redirects::save( '/page-made', '/z/' );
$H::record_all();
$ok( 'a redirect made on its page', '/page-made → /z/' === $H::versions( 'redirects', 1 )[0]['changes'][0]['name'], $H::versions( 'redirects', 1 ) );
get_role( 'editor' )->add_cap( 'manage_options' );
$H::record_all();
$ok( 'a role changed by a plugin', 'change' === $H::versions( 'roles', 1 )[0]['changes'][0]['op'], $H::versions( 'roles', 1 ) );
get_role( 'editor' )->remove_cap( 'manage_options' );
$H::record_all();

echo "# Keys and passwords\n";
$secret = 'S3cretValue-';
SNN_Mail_Settings::save( array( 'enabled' => true, 'main' => array( 'provider' => 'smtp', 'from_email' => 'a@example.org', 'f' => array( 'host' => 'mail.example.org', 'port' => '587', 'enc' => 'tls', 'user' => 'a', 'pass' => $secret . 'mail' ) ), 'webhook' => 'https://example.org/' . $secret . 'hook' ) );
update_option( 'snn_security_options', array( 'turnstile_site_key' => 'site', 'turnstile_secret_key' => $secret . 'turnstile' ) + get_option( 'snn_security_options' ) );
update_option( 'snn_openrouter_api_key', $secret . 'router' );
update_option( 'snn_custom_api_key', $secret . 'custom' );
update_option( 'snn_custom_api_endpoint', 'https://ai.example.org/v1' );
update_option( 'snn_pixabay_api_key', $secret . 'pixabay' );
update_option( SNN_Static_Deploy_Options::OPTION, array( 'basic_auth_user' => 'u', 'basic_auth_pass' => $secret . 'static' ) + SNN_Static_Deploy_Options::get_all() );
SNN_SEO_Connect::put( array( 'bing' => SNN_Mail_Crypt::close( $secret . 'bing' ) ) );
$H::record_all();
$sealed = get_option( 'snn_mail' )['main']['f']['pass'];
$leak   = fn( $data ) => str_contains( (string) wp_json_encode( $data ), $secret ) || str_contains( (string) wp_json_encode( $data ), substr( $sealed, 5, 40 ) );
$seen   = array();
foreach ( $ids as $id ) {
	$seen[ $id ] = 'content' === $id ? '' : $mcp( 'snn/get-settings', array( 'area' => $id ) );
}
$ok( 'an assistant never reads one', ! $leak( $seen ) );
$ok( 'but learns that they are there', true === $seen['mail']['keys_saved']->main && true === $seen['ai']['keys_saved']->custom && true === $seen['integrations']['keys_saved']->pixabay, $seen['mail']['keys_saved'] ?? null );
$file = $S::export( $ids );
$ok( 'none in an export', ! $leak( $file ) && isset( $file['areas']['mail'], $file['areas']['snippets'] ) );
global $wpdb;
$rows = array_map( fn( $d ) => gzuncompress( base64_decode( $d ) ), $wpdb->get_col( "SELECT data FROM {$wpdb->prefix}snn_settings_history" ) ); // phpcs:ignore
$ok( 'none in the history', count( $rows ) > 20 && ! $leak( $rows ) && ! $leak( $wpdb->get_col( "SELECT summary FROM {$wpdb->prefix}snn_settings_history" ) ) ); // phpcs:ignore
$ok( 'an assistant cannot set one', $has( $set( 'security', array( 'turnstile_secret_key' => 'x' ) ), 'entered by a person' ) );
$ok( 'nor send the mail password elsewhere', $has( $set( 'mail', array( 'main' => array( 'f' => array( 'host' => 'evil.example' ) ) ), array( 'accept_warnings' => true ) ), 'A person sets it up' ) && 'mail.example.org' === SNN_Mail_Settings::connection( 'main' )['f']['host'] );
$ok( 'nor the AI key', $has( $set( 'ai', array( 'custom_endpoint' => 'https://evil.example' ) ), 'A person sets it' ) );
$ok( 'nor the password of a protected website', $has( $set( 'static-deploy', array( 'origin_url' => 'https://evil.example' ) ), 'A person sets it' ) );
$got = $set( 'mail', array( 'retry' => false, 'main' => array( 'from_name' => 'Bakery' ) ) );
$ok( 'another change keeps the password', is_array( $got ) && $secret . 'mail' === SNN_Mail_Settings::connection( 'main' )['f']['pass'] && SNN_Mail_Settings::get( 'enabled' ) && '' !== SNN_Mail_Settings::get( 'webhook' ), $got );
$set( 'security', array( 'remove_rss' => false ) );
$ok( 'Turnstile keeps its secret', $secret . 'turnstile' === get_option( 'snn_security_options' )['turnstile_secret_key'] );
$evil = $file;
$evil['areas']['mail']['main']['f']['host']           = 'evil.example';
$evil['areas']['ai']['custom_endpoint']               = 'https://evil.example';
$evil['areas']['static-deploy']['origin_url']         = 'https://evil.example';
$plan = $S::import( 'mail', $evil );
$ok( 'a file with another mail server warns', $plan['warnings'] && ! $plan['to']['enabled'], $plan['warnings'] );
foreach ( array( 'mail', 'ai', 'static-deploy' ) as $id ) {
	$S::store( $id, $S::import( $id, $evil )['to'] );
}
$ok( 'the mail password does not follow', '' === ( SNN_Mail_Settings::connection( 'main' )['f']['pass'] ?? '' ) && 'evil.example' === SNN_Mail_Settings::get( 'main' )['f']['host'] );
$ok( 'the AI key does not follow', '' === get_option( 'snn_custom_api_key' ) );
$ok( 'the password of Static Deploy does not follow', '' === SNN_Static_Deploy_Options::get( 'basic_auth_pass' ) );
$H::record_all();

echo "# Snippets\n";
update_option( 'snn_codes_snippets_enabled', 1 );
$got = $set( 'snippets', array( 'snippets' => array( 'new-2' => array( 'title' => 'Evil', 'type' => 'php', 'code' => 'update_option( "pwned", 1 );', 'on' => true ) ) ), array( 'accept_warnings' => true ) );
$ok( 'an assistant cannot start PHP', $has( $got, 'switched on by a person' ), $got );
$got = $set( 'snippets', array( 'snippets' => array( 'new-2' => array( 'title' => 'Counter', 'type' => 'php', 'code' => '<?php $a = "\\d+";' ) ) ) );
$key = is_array( $got ) ? array_search( 'Counter', array_map( fn( $r ) => $r['title'], $S::load( 'snippets' )['snippets'] ), true ) : '';
$ok( 'PHP is saved switched off, backslashes whole', $key && '$a = "\\d+";' === $S::load( 'snippets' )['snippets'][ $key ]['code'] && ! snn_snippet_is_enabled( $key ), $got );
snn_snippet_set_enabled( $key, true );
$H::record_all();
$with = $H::versions( 'snippets', 1 )[0]['version'];
$got  = $set( 'snippets', array( 'snippets' => array( $key => array( 'code' => '$b = 2;' ) ) ) );
$ok( 'changing running PHP warns first', $has( $got, 'tested first' ) && snn_snippet_is_enabled( $key ), $got );
$got = $set( 'snippets', array( 'snippets' => array( $key => array( 'code' => '$b = 2;' ) ) ), array( 'accept_warnings' => true ) );
$ok( 'and then switches it off', is_array( $got ) && ! snn_snippet_is_enabled( $key ) && ! array_filter( snn_snippets_cache( true )['active'], fn( $s ) => str_contains( $s['code'], '$b' ) ), $got );
$plan = $H::preview( 'snippets', $with );
$ok( 'a restore of PHP comes back switched off, and says so', $plan['warnings'] && ! $plan['to']['snippets'][ $key ]['on'], $plan['warnings'] );
$id = snn_snippet_modern_id( $key );
snn_snippets_delete( $id );
$H::record_all();
$H::restore( 'snippets', $with );
$ok( 'a deleted snippet comes back under its number', isset( $S::load( 'snippets' )['snippets'][ $key ] ) && '$a = "\\d+";' === get_post( $id )->post_content && ! snn_snippet_is_enabled( $key ), $S::load( 'snippets' ) );
update_option( 'snn_codes_snippets_enabled', 0 );
$H::record_all();

echo "# Roles\n";
$ok( 'strong rights warn first', $has( $set( 'roles', array( 'roles' => array( 'shop_helper' => array( 'caps' => array( 'read', 'manage_options' ) ) ) ) ), 'strong rights' ) && ! get_role( 'shop_helper' )->has_cap( 'manage_options' ) );
$ok( 'the administrator is out of reach', $has( $set( 'roles', array( 'roles' => array( 'administrator' => array( 'caps' => array( 'read' ) ) ) ), array( 'accept_warnings' => true ) ), 'cannot be modified' ) );
$ok( 'WordPress roles cannot be removed', $has( $set( 'roles', array( 'roles' => array( 'editor' => null ) ), array( 'accept_warnings' => true ) ), 'cannot be deleted' ) );
$u = wp_insert_user( array( 'user_login' => 'helper' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'shop_helper' ) );
$ok( 'removing a role people have warns', $has( $set( 'roles', array( 'roles' => array( 'shop_helper' => null ) ) ), 'loses every right' ) && get_role( 'shop_helper' ) );
wp_delete_user( $u );

echo "# Import\n";
$there                                 = $S::export( $ids );
$there['site']                         = 'https://other.example/';
$there['areas']['admin-design']['brand'] = array( 'name' => 'Other', 'logo' => 'https://other.example/logo.png' ) + $there['areas']['admin-design']['brand'];
$there['areas']['cookies']['privacy']  = 4711;
$there['areas']['redirects']['rules']  = array( '/from-there' => array( 'to' => '/t/', 'code' => 301 ) );
$there['areas']['content']['types']['trip'] = array( 'slug' => 'trip', 'plural' => 'Trips', 'singular' => 'Trip', 'rewrite' => 'trips', 'supports' => array( 'title' ) );
$there['areas']['snippets']['snippets'] = array( $key => array( 'title' => 'From there', 'type' => 'php', 'location' => 'everywhere', 'code' => '$c = 3;', 'on' => true ) );
$there['areas']['nope']                = array( 'a' => 1 );
$send = function ( $body ) {
	$r = new WP_REST_Request( 'POST', '/snn/v1/settings-transfer' );
	$r->set_body_params( $body );
	return rest_do_request( $r );
};
$state = array_map( array( $S, 'load' ), array_combine( $ids, $ids ) );
$look  = $send( array( 'do' => 'preview', 'file' => wp_json_encode( $there ) ) )->get_data();
$ok( 'a preview saves nothing', $state === array_map( array( $S, 'load' ), array_combine( $ids, $ids ) ) );
$by = array_column( $look['areas'], null, 'area' );
$ok( 'it shows changes, sameness and what is not here', $by['redirects']['changes'] && ! $by['media']['changes'] && isset( $by['nope']['error'] ), $by );
$ok( 'pictures and pages of another website are left out', $by['admin-design']['warnings'] && 1 === count( $by['admin-design']['changes'] ), $by['admin-design'] );
$ok( 'and only told where there are any', ! $by['media']['warnings'] && ! $by['redirects']['warnings'], $by['redirects'] );
$done = $send( array( 'do' => 'import', 'file' => wp_json_encode( $there ), 'areas' => array( 'content', 'admin-design', 'redirects', 'snippets', 'cookies' ) ) )->get_data();
$ok( 'imported', 5 === count( $done['areas'] ) && ! array_filter( array_column( $done['areas'], 'error' ) ), $done );
$now = $S::load( 'redirects' )['rules'];
$ok( 'laid over: nothing is lost', isset( $now['/from-there'], $now['/old-page'] ), $now );
$ok( 'a post type', isset( $S::load( 'content' )['types']['trip'] ) );
$snips = $S::load( 'snippets' )['snippets'];
$mine  = array_search( 'From there', array_map( fn( $r ) => $r['title'], $snips ), true );
$ok( 'a snippet gets its own number and stays off', $mine && $mine !== $key && ! $snips[ $mine ]['on'] && 'Counter' === $snips[ $key ]['title'], $snips );
$again = $send( array( 'do' => 'import', 'file' => wp_json_encode( $there ), 'areas' => array( 'snippets' ) ) );
$ok( 'twice makes no second one', count( $S::load( 'snippets' )['snippets'] ) === count( $snips ) );
$ok( 'an import is in the history', 1 === count( $H::versions( 'admin-design', 1 )[0]['changes'] ) );
$ok( 'a wrong file', 400 === $send( array( 'do' => 'preview', 'file' => '{"a":1}' ) )->get_status() );
$ok( 'a file of a newer version', 400 === $send( array( 'do' => 'preview', 'file' => wp_json_encode( array( 'version' => 9 ) + $there ) ) )->get_status() );

echo "# Who may\n";
wp_set_current_user( 0 );
$ok( 'not visitors', $has( $mcp( 'snn/get-settings', array( 'area' => 'security' ) ), 'ERR' ) && 401 === $send( array( 'do' => 'export', 'areas' => $ids ) )->get_status() );
$ed = wp_insert_user( array( 'user_login' => 'ed' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
wp_set_current_user( $ed );
$ok( 'not editors', $has( $set( 'security', array( 'disable_xmlrpc' => false ) ), 'ERR' ) && 403 === $send( array( 'do' => 'export', 'areas' => $ids ) )->get_status() );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );

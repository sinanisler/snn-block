<?php
/**
 * The native MCP tools: pages, classes, templates and media made of our own blocks and settings.
 *
 *   snn/start-here       read    the guide, the blocks and the state of the site
 *   snn/get-page         read    a page as an outline, or one block in full
 *   snn/build-page       write   a new page, or the whole content of one
 *   snn/edit-page        write   operations on single blocks, all or nothing
 *   snn/undo-page        write   back to the state before a write
 *   snn/get-classes      read    the global classes
 *   snn/save-classes     write   make, change, rename and remove global classes
 *   snn/list-templates   read    templates and template parts
 *   snn/open-template    write   make a template editable, or create it
 *   snn/upload-media     write   a file into the media library
 *   snn/design-history   read    earlier versions of the design, and what is different in one
 *   snn/restore-design   write   an earlier version back, or a part of it
 *   snn/name-design      write   name the design as it is now, so it stays
 *   snn/get-fields       read    the custom field groups, the types and how to show them
 *   snn/save-field-group write   make, change or delete a group (admins)
 *   snn/get-field-values, snn/set-field-values  read, write  of a post, term, user or the options pages
 *   snn/get-content-types  read  the post types and taxonomies
 *   snn/save-post-type, snn/save-taxonomy  write  make, change or switch off one (admins)
 *   snn/settings-history, snn/restore-settings  read, write  earlier versions of post types, taxonomies and field groups
 *   snn/get-settings, snn/save-settings  read, write  every settings page (admins; group Settings)
 *   snn/list-patterns, snn/insert-pattern  read, write  the pattern library
 *   snn/apply-design     write   a palette, fonts, sizes and corners for the whole website
 *   snn/update-site-settings  write  site name, tagline, icon, start page and blog page
 *
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-snn-native-check.php';
require_once __DIR__ . '/class-snn-native-tree.php';
require_once __DIR__ . '/class-snn-native-page.php';
require_once __DIR__ . '/guide.php';
if ( class_exists( 'SNN_Fields' ) ) {
	require_once __DIR__ . '/fields.php';
}

require_once __DIR__ . '/content-model.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/design-library.php';

/** The abilities of this file, by group of the MCP settings. */
function snn_native_ability_names() {
	$fields = class_exists( 'SNN_Fields' );
	$model  = snn_feature_enabled( 'snn-custom-post-types' );
	return array(
		'content' => array_merge( $fields ? array( 'snn/get-fields', 'snn/get-field-values', 'snn/set-field-values' ) : array(), $model ? array( 'snn/get-content-types' ) : array(), array( 'snn/start-here', 'snn/get-page', 'snn/build-page', 'snn/edit-page', 'snn/undo-page', 'snn/upload-media', 'snn/list-patterns', 'snn/insert-pattern' ) ),
		'design'  => array( 'snn/get-classes', 'snn/save-classes', 'snn/list-templates', 'snn/open-template', 'snn/design-history', 'snn/restore-design', 'snn/name-design', 'snn/apply-design' ),
		'site'    => array_merge( array( 'snn/update-site-settings' ), $fields ? array( 'snn/save-field-group' ) : array(), $model ? array( 'snn/save-post-type', 'snn/save-taxonomy' ) : array(), array( 'snn/settings-history', 'snn/restore-settings' ) ),
		'settings' => array( 'snn/get-settings', 'snn/save-settings' ),
	);
}

add_action( 'wp_abilities_api_init', 'snn_register_native_abilities' );
function snn_register_native_abilities() {
	$edit    = function () {
		return current_user_can( 'edit_posts' );
	};
	$design  = function () {
		return current_user_can( 'edit_theme_options' );
	};
	$object  = array( 'type' => 'object' );
	$guards  = array(
		'dry_run'         => array( 'type' => 'boolean', 'default' => false, 'description' => 'Check everything and report, save nothing.' ),
		'expected_digest' => array( 'type' => 'string', 'description' => 'The digest you got when you read the page. The write is refused when the page changed since.' ),
		'force'           => array( 'type' => 'boolean', 'default' => false, 'description' => 'Write although the page is open in the editor. Only when the user says so.' ),
	);
	$blocks  = array( 'type' => array( 'array', 'object', 'string' ), 'description' => 'Block objects: {block, name, id, tag, text, classes, css_classes, set, tablet, mobile, views, hover, states, css, children}, or {component, props, slots}. See snn/start-here. Block markup as text works too.' );
	$add     = function ( $name, $label, $description, array $properties, array $required, $callback, $permission, $readonly, $idempotent = false ) use ( $object ) {
		$schema = array( 'type' => 'object', 'properties' => $properties ? $properties : new stdClass() );
		if ( $required ) {
			$schema['required'] = $required;
		}
		wp_register_ability(
			$name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => 'content',
				'input_schema'        => $schema,
				'output_schema'       => $object,
				'execute_callback'    => function ( $input ) use ( $callback ) {
					return call_user_func( $callback, is_array( $input ) ? $input : array() );
				},
				'permission_callback' => $permission,
				'meta'                => array( 'show_in_rest' => true, 'readonly' => $readonly, 'destructive' => false, 'idempotent' => $readonly || $idempotent ),
			)
		);
	};

	if ( class_exists( 'SNN_Fields' ) ) {
		$where = array( 'post_id' => array( 'type' => 'integer' ), 'term_id' => array( 'type' => 'integer' ), 'user_id' => array( 'type' => 'integer' ), 'options' => array( 'type' => 'boolean', 'description' => 'true for the options pages.' ) );
		$add( 'snn/get-fields', __( 'Get Custom Fields', 'snn' ), __( 'The custom field groups of this site, the field types with the form of their values, and how to show, loop through and sort by a field.', 'snn' ), array(), array(), 'snn_native_get_fields', $edit, true );
		$add( 'snn/save-field-group', __( 'Save Field Group', 'snn' ), __( 'Make or change a group of custom fields. With the id of a group only the keys you send change; fields is always the whole list. Without id a new group. Call snn/get-fields first.', 'snn' ), array( 'group' => array( 'type' => 'object', 'description' => '{id?, title, icon (dashicon name), position: below or side, places: {types: [post types], taxes: [taxonomies], users: bool, options: bool}, fields: [{label, name, type, help, required, width (percent), showIf: {field, op: is, not, filled or empty, value}, and the settings of the type}]}. To rename a field and keep its values send was: the old name.' ), 'delete' => array( 'type' => 'boolean', 'description' => 'Delete the group with group.id. Only when the user says so.' ), 'dry_run' => $guards['dry_run'] ), array( 'group' ), 'snn_native_save_field_group', fn() => current_user_can( 'manage_options' ), false );
		$add( 'snn/get-field-values', __( 'Get Field Values', 'snn' ), __( 'The values of the custom fields of a post, term, user or the options pages.', 'snn' ), $where, array(), 'snn_native_field_values', $edit, true );
		$add( 'snn/set-field-values', __( 'Set Field Values', 'snn' ), __( 'Fill in custom fields by name. Only the names you send change; an empty text removes a value. A wrong value is named with the right form, and nothing is saved.', 'snn' ), $where + array( 'values' => array( 'type' => 'object', 'description' => '{"start": "2027-02-20", "program": [{"time": "18:00", "item": "Doors open"}]}' ) ), array( 'values' ), 'snn_native_set_field_values', $edit, false, true );
	}

	$admin = fn() => current_user_can( 'manage_options' );
	if ( snn_feature_enabled( 'snn-custom-post-types' ) ) {
		$args = fn( $names ) => array( 'type' => 'object', 'description' => 'true or false: ' . implode( ', ', $names ) . '.' );
		$add( 'snn/get-content-types', __( 'Get Post Types and Taxonomies', 'snn' ), __( 'The custom post types and taxonomies of this site with their settings and numbers, the ones of WordPress and plugins, and the presets.', 'snn' ), array(), array(), 'snn_native_get_content_types', $edit, true );
		$add( 'snn/save-post-type', __( 'Save Post Type', 'snn' ), __( 'Make or change a custom post type. With the slug of an existing one only the keys you send change. Answers with undo_version. Call snn/get-content-types first.', 'snn' ), array( 'post_type' => array( 'type' => 'object', 'properties' => array( 'slug' => array( 'type' => 'string', 'description' => 'Up to 20 characters. New one: made from singular when missing.' ), 'new_slug' => array( 'type' => 'string', 'description' => 'Rename: posts, taxonomies and field groups move along. Only when the user says so.' ), 'plural' => array( 'type' => 'string' ), 'singular' => array( 'type' => 'string' ), 'icon' => array( 'type' => 'string', 'description' => 'Dashicon name.' ), 'rewrite' => array( 'type' => 'string', 'description' => 'Base of the addresses. New one: made from plural when missing.' ), 'active' => array( 'type' => 'boolean', 'description' => 'false switches it off and keeps its posts.' ), 'supports' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'The whole list: ' . implode( ', ', SNN_Content_Model::SUPPORTS ) . '.' ), 'args' => $args( array_keys( SNN_Content_Model::TYPE_ARGS ) ) ) ), 'preset' => array( 'type' => 'string', 'enum' => array_keys( SNN_Content_Model::presets() ), 'description' => 'For a new one: starts with these names, taxonomy and fields. What you send in post_type wins.' ), 'dry_run' => $guards['dry_run'] ), array( 'post_type' ), 'snn_native_save_post_type', $admin, false );
		$add( 'snn/save-taxonomy', __( 'Save Taxonomy', 'snn' ), __( 'Make or change a custom taxonomy, for own post types or those of WordPress and plugins. With the slug of an existing one only the keys you send change. Answers with undo_version.', 'snn' ), array( 'taxonomy' => array( 'type' => 'object', 'properties' => array( 'slug' => array( 'type' => 'string', 'description' => 'Up to 32 characters.' ), 'new_slug' => array( 'type' => 'string', 'description' => 'Rename: terms and field groups move along. Only when the user says so.' ), 'plural' => array( 'type' => 'string' ), 'singular' => array( 'type' => 'string' ), 'rewrite' => array( 'type' => 'string' ), 'active' => array( 'type' => 'boolean' ), 'post_types' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'The whole list of slugs.' ), 'terms' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Names of terms to add. Nothing is removed.' ), 'args' => $args( array_keys( SNN_Content_Model::TAX_ARGS ) ) ) ), 'dry_run' => $guards['dry_run'] ), array( 'taxonomy' ), 'snn_native_save_taxonomy', $admin, false );
	}
	$which = array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'post_types', 'taxonomies', 'field_groups' ) ), 'description' => 'Only for the area content: only these parts. Without it all.' );
	$area  = array( 'type' => 'string', 'default' => 'content', 'description' => 'content: post types, taxonomies and field groups. Or an area of snn/get-settings.' );
	$add( 'snn/settings-history', __( 'Settings History', 'snn' ), __( 'Earlier versions of settings: when, who, what changed. With version: what a restore would change now.', 'snn' ), array( 'area' => $area, 'version' => array( 'type' => 'integer' ), 'parts' => $which, 'limit' => array( 'type' => 'integer', 'default' => 20 ) ), array(), 'snn_native_settings_history', $admin, true );
	$add( 'snn/restore-settings', __( 'Restore Settings', 'snn' ), __( 'Puts an earlier version of settings back. To undo a change, use its undo_version with the same area. Answers with an undo_version of its own.', 'snn' ), array( 'area' => $area, 'version' => array( 'type' => 'integer' ), 'parts' => $which, 'accept_warnings' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Go on although it warns. Only when the user says so.' ), 'dry_run' => $guards['dry_run'] ), array( 'version' ), 'snn_native_restore_settings', $admin, false );
	$add( 'snn/get-settings', __( 'Get Settings', 'snn' ), __( 'The settings pages of the theme: security, redirects, mail, roles, cookies, SEO, admin design, code snippets, languages and more. Without area the list of areas; with area its settings. Keys and passwords are never shown, only whether they are saved.', 'snn' ), array( 'area' => array( 'type' => 'string' ), 'find' => array( 'type' => 'string', 'description' => 'Only redirects, snippets or roles that contain this.' ) ), array(), 'snn_native_get_settings', $admin, true );
	$add( 'snn/save-settings', __( 'Save Settings', 'snn' ), __( 'Changes settings of one area. Only the keys you send change: objects are merged, lists are replaced, null removes a row. A wrong value is named and nothing is saved. Read the area first with snn/get-settings. Answers with undo_version for snn/restore-settings.', 'snn' ), array( 'area' => array( 'type' => 'string' ), 'settings' => array( 'type' => 'object', 'description' => '{"disable_xmlrpc": true}, or for redirects {"rules": {"/old/": {"to": "/new/", "code": 301}}}' ), 'accept_warnings' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Go on although it warns. Only when the user says so.' ), 'dry_run' => $guards['dry_run'] ), array( 'area', 'settings' ), 'snn_native_save_settings', $admin, false );

	$add( 'snn/start-here', __( 'Start here', 'snn' ), __( 'Call this first. How to build with the blocks of this site, the list of blocks, and what the site has: colors, variables, fonts, classes, components and screen sizes.', 'snn' ), array(), array(), 'snn_native_start_here', $edit, true );

	$add(
		'snn/get-page',
		__( 'Get Page', 'snn' ),
		__( 'Read a page, post, template or component: an outline with the id, tag, classes and text of every block, and the digest for a later write. With block: that block in full, in the shape snn/edit-page and snn/build-page take. With find: only the blocks whose text, name, class or id contains it.', 'snn' ),
		array(
			'post_id' => array( 'type' => 'integer' ),
			'block'   => array( 'type' => 'string', 'description' => 'A block id from the outline: returns it in full.' ),
			'full'    => array( 'type' => 'boolean', 'default' => false, 'description' => 'The whole page as block objects instead of the outline.' ),
			'find'    => array( 'type' => 'string' ),
			'depth'   => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Levels of the outline; 0 is all.' ),
		),
		array( 'post_id' ),
		'snn_native_get_page',
		$edit,
		true
	);

	$add( 'snn/list-patterns', __( 'List Patterns', 'snn' ), __( 'Ready sections made of the blocks of this website (openers, services, prices, team, contact, header, footer ...), with the content each one takes, and the design presets: palettes, backgrounds, font pairs. find searches by purpose.', 'snn' ), array( 'find' => array( 'type' => 'string' ) ), array(), 'snn_native_list_patterns', $edit, true );
	$add( 'snn/insert-pattern', __( 'Insert Pattern', 'snn' ), __( 'Puts a pattern on a page with your content. It becomes normal blocks. Call snn/list-patterns first. Without before, after or into it goes to the end.', 'snn' ), array( 'post_id' => array( 'type' => 'integer' ), 'pattern' => array( 'type' => 'string' ), 'content' => array( 'type' => 'object', 'description' => '{"title": "", "text": "", "eyebrow": "", "buttons": [["Label", "{site_url}/contact/"]], "picture": 12, "items": [["Title", "Text"]]}' ), 'tone' => array( 'type' => 'string', 'enum' => SNN_Patterns::TONES, 'default' => 'light' ), 'before' => array( 'type' => 'string', 'description' => 'A block id.' ), 'after' => array( 'type' => 'string' ), 'into' => array( 'type' => 'string' ), 'position' => array( 'type' => array( 'string', 'integer' ), 'description' => 'start, end or a number.' ) ) + $guards, array( 'post_id', 'pattern', 'content' ), 'snn_native_insert_pattern', $edit, false );
	$add( 'snn/apply-design', __( 'Apply Design', 'snn' ), __( 'Changes the look of the whole website: colors (a palette, or primary and accent), background, fonts, text size, space and corners. Only what you send changes. Everything built with the names of the presets follows. Answers with undo_version for snn/restore-design. Values: snn/list-patterns.', 'snn' ), array( 'palette' => array( 'type' => 'string' ), 'primary' => array( 'type' => 'string', 'description' => '#rrggbb' ), 'accent' => array( 'type' => 'string', 'description' => '#rrggbb' ), 'ground' => array( 'type' => 'string' ), 'pair' => array( 'type' => 'string' ), 'text' => array( 'type' => 'string' ), 'space' => array( 'type' => 'string' ), 'shape' => array( 'type' => 'string' ), 'dry_run' => $guards['dry_run'] ), array(), 'snn_native_apply_design', $design, false );

	$add(
		'snn/build-page',
		__( 'Build Page', 'snn' ),
		__( 'Make a page from blocks. Without post_id a new one (draft unless status says otherwise); with post_id the whole content of that page is replaced (to change a part, use snn/edit-page). Any mistake is listed and nothing is saved.', 'snn' ),
		array(
			'title'          => array( 'type' => 'string' ),
			'blocks'         => $blocks,
			'post_id'        => array( 'type' => 'integer', 'description' => 'Replace the content of this page.' ),
			'post_type'      => array( 'type' => 'string', 'default' => 'page', 'description' => 'page, post or another content type of the site.' ),
			'status'         => array( 'type' => 'string', 'enum' => array( 'draft', 'publish', 'pending', 'private' ) ),
			'slug'           => array( 'type' => 'string' ),
			'parent'         => array( 'type' => 'integer' ),
			'excerpt'        => array( 'type' => 'string' ),
			'featured_image' => array( 'type' => 'integer', 'description' => 'Media id.' ),
			'template'       => array( 'type' => 'string', 'description' => 'A page template, for example snn-canvas: only your blocks, no header or footer.' ),
		) + $guards,
		array( 'blocks' ),
		'snn_native_build_page',
		$edit,
		false
	);

	$add(
		'snn/edit-page',
		__( 'Edit Page', 'snn' ),
		__( 'Change single blocks of a page. operations run in order; if one fails, nothing is saved. target is a block id from snn/get-page.
set: {op, target, set, tablet, mobile, hover, states, tag, text, name, id, css, classes, add_classes, remove_classes}: only what you send changes; null removes a value. For a component: props.
insert: {op, blocks, before | after | into: id, position: start | end | number}
move: {op, target, before | after | into: id, position}
duplicate, delete, unwrap: {op, target}
replace: {op, target, blocks}
wrap: {op, targets: [ids next to each other], with: {block: "div"}}
replace_text: {op, find, replace, target?}', 'snn' ),
		array(
			'post_id'    => array( 'type' => 'integer' ),
			'operations' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'minItems' => 1, 'maxItems' => 200 ),
		) + $guards,
		array( 'post_id', 'operations' ),
		'snn_native_edit_page',
		$edit,
		false
	);

	$add(
		'snn/undo-page',
		__( 'Undo Page', 'snn' ),
		__( 'Put a page back to an earlier state: revision is the undo_revision of a write. Without revision it lists the states there are. The undo can be undone too.', 'snn' ),
		array(
			'post_id'  => array( 'type' => 'integer' ),
			'revision' => array( 'type' => 'integer' ),
			'force'    => $guards['force'],
		),
		array( 'post_id' ),
		'snn_native_undo_page',
		$edit,
		false
	);

	$add(
		'snn/get-classes',
		__( 'Get Classes', 'snn' ),
		__( 'The global classes: name, category, lock and on how many pages each is used. With names: their styles in full, in the shape snn/save-classes takes, and the pages.', 'snn' ),
		array(
			'names'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			'search' => array( 'type' => 'string' ),
		),
		array(),
		'snn_native_get_classes',
		$edit,
		true
	);

	$add(
		'snn/save-classes',
		__( 'Save Classes', 'snn' ),
		__( 'Make or change global classes, by name. Only what you send changes; null removes a value. Changing a class changes every page that uses it. classes: [{name, rename, category, set, tablet, mobile, views, hover, states, css}]. css may use %root% for the class. trash: names to move to the trash (blocks keep their other styles).', 'snn' ),
		array(
			'classes' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
			'trash'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			'dry_run' => $guards['dry_run'],
		),
		array(),
		'snn_native_save_classes',
		$design,
		false,
		true
	);

	$add( 'snn/list-templates', __( 'List Templates', 'snn' ), __( 'The templates and template parts (header, footer) of the site, and where each comes from.', 'snn' ), array(), array(), 'snn_native_list_templates', $design, true );

	$add(
		'snn/open-template',
		__( 'Open Template', 'snn' ),
		__( 'Make a template or template part editable and get its id for snn/get-page and snn/edit-page. One that does not exist is created (empty, or with blocks).', 'snn' ),
		array(
			'slug'   => array( 'type' => 'string', 'description' => 'For example single, archive, page, front-page, header, footer.' ),
			'kind'   => array( 'type' => 'string', 'enum' => array( 'template', 'part' ), 'default' => 'template' ),
			'area'   => array( 'type' => 'string', 'enum' => array( 'header', 'footer', 'uncategorized' ), 'description' => 'For a new part.' ),
			'title'  => array( 'type' => 'string' ),
			'blocks' => $blocks,
		),
		array( 'slug' ),
		'snn_native_open_template',
		$design,
		false,
		true
	);

	$parts = array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array_keys( SNN_Design_History::PARTS ) ), 'description' => 'Only these parts. Without it: the whole design.' );
	$add(
		'snn/design-history',
		__( 'Design History', 'snn' ),
		__( 'Earlier versions of the design: Global styles, global classes and global CSS together. Without version: the list, newest first (steps: true also shows the single steps of the last hour). With version: what would change by going back to it, and what in use would stop working.', 'snn' ),
		array(
			'version' => array( 'type' => 'integer' ),
			'parts'   => $parts,
			'steps'   => array( 'type' => 'boolean', 'default' => false ),
			'limit'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 20 ),
		),
		array(),
		'snn_native_design_history',
		$design,
		true
	);

	$add(
		'snn/restore-design',
		__( 'Restore Design', 'snn' ),
		__( 'Go back to an earlier version of the design. It changes the whole site. version is an id from snn/design-history, or the undo_version of a design change. The design of now stays in the history, so this can be undone too. When something in use would stop working, nothing is done and the warnings are returned: tell the user, then send accept_warnings: true if they agree.', 'snn' ),
		array(
			'version'         => array( 'type' => 'integer' ),
			'parts'           => $parts,
			'accept_warnings' => array( 'type' => 'boolean', 'default' => false ),
			'dry_run'         => $guards['dry_run'],
		),
		array( 'version' ),
		'snn_native_restore_design',
		$design,
		false
	);

	$add(
		'snn/name-design',
		__( 'Name Design', 'snn' ),
		__( 'Give the design as it is now a name, for example "Before redesign". A named version is never removed by itself. Do it before a big change.', 'snn' ),
		array( 'name' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ) ),
		array( 'name' ),
		'snn_native_name_design',
		$design,
		false
	);

	$add(
		'snn/update-site-settings',
		__( 'Update Site Settings', 'snn' ),
		__( 'Site name, tagline, logo, site icon, and which pages are the start page and the blog page. Send only what changes. The answer has the values before, so a change can be put back. Admins only.', 'snn' ),
		array(
			'title'      => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ),
			'tagline'    => array( 'type' => 'string', 'maxLength' => 300 ),
			'front_page' => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'The id of a published page. 0: the latest posts are the start page.' ),
			'posts_page' => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'The id of a published page that shows the list of posts (template home). Its own blocks are not shown. 0: none.' ),
			'logo'       => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Media id of the logo, shown by the tag {get_custom_logo} and in the header of the theme. 0: none.' ),
			'site_icon'  => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Media id of a square image, 512 px or more. 0: none.' ),
		),
		array(),
		'snn_native_update_site_settings',
		function () {
			return current_user_can( 'manage_options' );
		},
		false,
		true
	);

	$add(
		'snn/upload-media',
		__( 'Upload Media', 'snn' ),
		__( 'Put a file into the media library, from a public https address or as base64 with a filename. Returns the id for imageId and the address.', 'snn' ),
		array(
			'url'      => array( 'type' => 'string' ),
			'base64'   => array( 'type' => 'string' ),
			'filename' => array( 'type' => 'string', 'description' => 'With its ending, for example team.jpg.' ),
			'alt'      => array( 'type' => 'string' ),
			'title'    => array( 'type' => 'string' ),
		),
		array(),
		'snn_native_upload_media',
		function () {
			return current_user_can( 'upload_files' );
		},
		false
	);
}

/* ----------------------------------------------------------------------
 * Pages
 * ------------------------------------------------------------------- */

/** Where a page is seen. A template, a header or a component has no address of its own. */
function snn_native_url( WP_Post $post ) {
	if ( in_array( $post->post_type, array( 'wp_template', 'wp_template_part', SNN_Components::POST_TYPE ), true ) ) {
		return '';
	}
	return (string) ( 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post ) );
}

function snn_native_get_page( array $input ) {
	$post = SNN_Native_Page::post( $input['post_id'] ?? 0 );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$blocks = SNN_Native_Page::blocks( $post->post_content );
	$out    = array(
		'post_id' => $post->ID,
		'title'   => $post->post_title,
		'type'    => $post->post_type,
		'status'  => $post->post_status,
		'digest'  => SNN_Native_Page::digest( $post->post_content ),
		'url'     => snn_native_url( $post ),
	);
	$open = SNN_Native_Page::open_by( $post->ID );
	if ( '' !== $open ) {
		$out['open_in_editor_by'] = $open;
	}
	if ( ! empty( $input['block'] ) ) {
		$path = SNN_Native_Page::find( $blocks, $input['block'] );
		if ( null === $path ) {
			return new WP_Error( 'snn_native_no_block', sprintf( 'No block "%s" on this page.', $input['block'] ), array( 'status' => 404 ) );
		}
		$out['block'] = SNN_Native_Tree::to_node( SNN_Native_Page::at( $blocks, $path ) );
		return $out;
	}
	if ( ! empty( $input['full'] ) ) {
		$out['blocks'] = SNN_Native_Tree::to_nodes( $blocks );
		return $out;
	}
	$outline = SNN_Native_Tree::outline( $blocks, (int) ( $input['depth'] ?? 0 ) );
	if ( isset( $input['find'] ) && '' !== trim( (string) $input['find'] ) ) {
		$needle = mb_strtolower( trim( (string) $input['find'] ) );
		$found  = array();
		$walk   = function ( array $list, $place ) use ( &$walk, &$found, $needle ) {
			foreach ( array_values( $list ) as $i => $b ) {
				$here  = '' === $place ? '@' . $i : $place . '.' . $i;
				$line  = SNN_Native_Tree::outline( array( array( 'innerBlocks' => array() ) + $b ) );
				$line  = str_replace( '[@0]', '[' . $here . ']', $line );
				$words = SNN_Native_Tree::text_of( $b ) . ' ' . ( $b['attrs']['metadata']['name'] ?? '' ) . ' ' . $line;
				if ( false !== mb_strpos( mb_strtolower( $words ), $needle ) ) {
					$found[] = $line;
				}
				$walk( $b['innerBlocks'], $here );
			}
		};
		$walk( $blocks, '' );
		$out['found'] = $found;
		return $out;
	}
	$out['outline'] = '' === $outline ? '(empty page)' : $outline;
	$code           = snn_page_code_for_post( $post->ID );
	if ( '' !== $code['css'] || '' !== $code['js'] ) {
		$out['page_code'] = array( 'css_bytes' => strlen( $code['css'] ), 'js_bytes' => strlen( $code['js'] ) );
	}
	return $out;
}

function snn_native_build_page( array $input ) {
	$post = null;
	if ( ! empty( $input['post_id'] ) ) {
		$post = SNN_Native_Page::post( $input['post_id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$ok = empty( $input['dry_run'] ) ? SNN_Native_Page::guard( $post, $input ) : true;
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
	}
	$type_name = $post ? $post->post_type : sanitize_key( $input['post_type'] ?? 'page' );
	$type      = snn_ability_post_type( $type_name );
	if ( ! $post && ( ! $type || in_array( $type_name, array( 'attachment', 'wp_template', 'wp_template_part' ), true ) || ! current_user_can( $type->cap->create_posts ) ) ) {
		return new WP_Error( 'permission_denied', sprintf( 'You cannot make "%s" here. Templates: snn/open-template.', $type_name ), array( 'status' => 403 ) );
	}
	$status = $input['status'] ?? ( $post ? null : 'draft' );
	if ( null !== $status && ( ! $type || ! snn_ability_can_use_status( $type, $status ) ) ) {
		return new WP_Error( 'permission_denied', sprintf( 'You cannot give this the status "%s".', sanitize_key( $status ) ), array( 'status' => 403 ) );
	}

	$errors = array();
	$blocks = SNN_Native_Tree::to_blocks( $input['blocks'] ?? null, $errors );
	$errors = array_merge( $errors, SNN_Native_Tree::structure_errors( $blocks ) );
	if ( ! $post && '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
		$errors[] = 'title: a new page needs one';
	}
	if ( ! empty( $input['template'] ) && ! get_block_template( get_stylesheet() . '//' . sanitize_title( $input['template'] ) ) ) {
		$errors[] = 'template: no template "' . sanitize_title( $input['template'] ) . '" (see snn/list-templates)';
	}
	if ( ! empty( $input['featured_image'] ) && ! wp_attachment_is_image( (int) $input['featured_image'] ) ) {
		$errors[] = 'featured_image: ' . (int) $input['featured_image'] . ' is not an image in the media library';
	}
	if ( ! empty( $input['parent'] ) && ! get_post( (int) $input['parent'] ) ) {
		$errors[] = 'parent: no page ' . (int) $input['parent'];
	}
	if ( $errors ) {
		return SNN_Native_Check::fail( $errors );
	}
	$check = SNN_Native_Page::render_check( $blocks, $post ? $post->ID : 0 );
	if ( empty( $check['ok'] ) ) {
		return SNN_Native_Check::fail( array( 'the page does not render: ' . $check['error'] ) );
	}
	if ( ! empty( $input['dry_run'] ) ) {
		return array( 'saved' => false, 'dry_run' => true, 'render' => $check, 'outline' => SNN_Native_Tree::outline( $blocks ) );
	}

	$fields = array();
	if ( isset( $input['title'] ) ) {
		$fields['post_title'] = sanitize_text_field( $input['title'] );
	}
	if ( null !== $status ) {
		$fields['post_status'] = $status;
	}
	if ( isset( $input['slug'] ) ) {
		$fields['post_name'] = sanitize_title( $input['slug'] );
	}
	if ( isset( $input['parent'] ) ) {
		$fields['post_parent'] = (int) $input['parent'];
	}
	if ( isset( $input['excerpt'] ) ) {
		$fields['post_excerpt'] = sanitize_textarea_field( $input['excerpt'] );
	}

	if ( $post ) {
		$saved = SNN_Native_Page::save( $post, $blocks, $fields );
		$id    = $post->ID;
	} else {
		$markup = SNN_Block_Ids::fill( serialize_blocks( $blocks ) );
		$id     = wp_insert_post( wp_slash( array( 'post_type' => $type_name, 'post_content' => $markup, 'post_author' => get_current_user_id() ) + $fields ), true );
		$stored = is_wp_error( $id ) ? '' : (string) get_post( $id )->post_content;
		$saved  = is_wp_error( $id ) ? $id : array( 'saved' => true, 'digest' => SNN_Native_Page::digest( $stored ), 'undo_revision' => 0, 'filtered' => trim( $stored ) !== trim( $markup ) );
	}
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	if ( isset( $input['template'] ) ) {
		'' === $input['template'] ? delete_post_meta( $id, '_wp_page_template' ) : update_post_meta( $id, '_wp_page_template', sanitize_title( $input['template'] ) );
	}
	if ( isset( $input['featured_image'] ) ) {
		$input['featured_image'] ? set_post_thumbnail( $id, (int) $input['featured_image'] ) : delete_post_thumbnail( $id );
	}
	return snn_native_answer( $id, $saved, $check );
}

/** The answer of a write: what was saved, where it is, and the page as it is now. */
function snn_native_answer( $id, array $saved, array $check, array $done = array() ) {
	$post = get_post( $id );
	$out  = array( 'post_id' => (int) $id ) + $saved;
	if ( empty( $out['filtered'] ) ) {
		unset( $out['filtered'] );
	} else {
		$out['warning'] = 'WordPress removed parts of the content, because this user may not post free HTML.';
	}
	if ( $done ) {
		$out['done'] = $done;
	}
	$out['status']   = $post->post_status;
	$out['url']      = snn_native_url( $post );
	$out['edit_url'] = get_edit_post_link( $id, 'raw' );
	$out['render']   = $check;
	$out['outline']  = SNN_Native_Tree::outline( SNN_Native_Page::blocks( $post->post_content ) );
	return $out;
}

function snn_native_edit_page( array $input ) {
	$post = SNN_Native_Page::post( $input['post_id'] ?? 0 );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	$dry = ! empty( $input['dry_run'] );
	$ok  = $dry ? true : SNN_Native_Page::guard( $post, $input );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$before = SNN_Native_Page::blocks( $post->post_content );
	$errors = array();
	$done   = array();
	$after  = SNN_Native_Page::apply( $before, (array) ( $input['operations'] ?? array() ), $errors, $done );
	if ( ! $errors ) {
		// Faults the page already had are not this change's.
		$errors = array_diff( SNN_Native_Tree::structure_errors( $after ), SNN_Native_Tree::structure_errors( $before ) );
	}
	if ( $errors ) {
		return SNN_Native_Check::fail( $errors );
	}
	$check = SNN_Native_Page::render_check( $after, $post->ID );
	if ( empty( $check['ok'] ) ) {
		return SNN_Native_Check::fail( array( 'the page does not render: ' . $check['error'] ) );
	}
	if ( serialize_blocks( $after ) === serialize_blocks( $before ) ) {
		return array( 'post_id' => $post->ID, 'saved' => false, 'note' => 'Nothing changed: the page already is like this.', 'done' => $done, 'digest' => SNN_Native_Page::digest( $post->post_content ) );
	}
	if ( $dry ) {
		return array( 'post_id' => $post->ID, 'saved' => false, 'dry_run' => true, 'done' => $done, 'render' => $check, 'outline' => SNN_Native_Tree::outline( $after ) );
	}
	$saved = SNN_Native_Page::save( $post, $after );
	return is_wp_error( $saved ) ? $saved : snn_native_answer( $post->ID, $saved, $check, $done );
}

function snn_native_undo_page( array $input ) {
	$post = SNN_Native_Page::post( $input['post_id'] ?? 0 );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( empty( $input['revision'] ) ) {
		$list = array();
		foreach ( wp_get_post_revisions( $post->ID, array( 'posts_per_page' => 20 ) ) as $rev ) {
			$list[] = array(
				'revision' => $rev->ID,
				'time'     => $rev->post_modified,
				'by'       => get_the_author_meta( 'display_name', $rev->post_author ),
				'now'      => $rev->post_content === $post->post_content,
			);
		}
		return array( 'post_id' => $post->ID, 'revisions' => $list );
	}
	$rev_id = (int) $input['revision'];
	$rev    = wp_get_post_revision( $rev_id ); // Takes its argument by reference.
	if ( ! $rev || (int) $rev->post_parent !== $post->ID ) {
		return new WP_Error( 'snn_native_no_revision', 'That is not an earlier state of this page. Call without revision to see them.', array( 'status' => 404 ) );
	}
	$ok = SNN_Native_Page::guard( $post, array( 'force' => ! empty( $input['force'] ) ) );
	if ( is_wp_error( $ok ) ) {
		return $ok;
	}
	$blocks = SNN_Native_Page::blocks( $rev->post_content );
	$saved  = SNN_Native_Page::save( $post, $blocks, array( 'post_title' => $rev->post_title, 'post_excerpt' => $rev->post_excerpt ) );
	return is_wp_error( $saved ) ? $saved : snn_native_answer( $post->ID, $saved, SNN_Native_Page::render_check( $blocks, $post->ID ), array( 'restored revision ' . $rev->ID ) );
}

/* ----------------------------------------------------------------------
 * Global classes
 * ------------------------------------------------------------------- */

function snn_native_get_classes( array $input ) {
	$store = SNN_Global_Classes::get();
	$cats  = array_column( $store['categories'], 'name', 'id' );
	$usage = SNN_Global_Classes::usage();
	$names = array_map( function ( $n ) {
		return ltrim( trim( (string) $n ), '.' );
	}, (array) ( $input['names'] ?? array() ) );
	$find  = (string) ( $input['search'] ?? '' );
	$out   = array();
	foreach ( $store['classes'] as $class ) {
		if ( ( $names && ! in_array( $class['name'], $names, true ) ) || ( '' !== $find && false === stripos( $class['name'], $find ) ) ) {
			continue;
		}
		$pages = $usage[ $class['id'] ] ?? array();
		$row   = array( 'name' => $class['name'], 'category' => $cats[ $class['category'] ] ?? '', 'used_on' => count( $pages ) );
		if ( ! empty( $class['locked'] ) ) {
			$row['locked'] = true;
		}
		if ( $names ) {
			$style = $class['style'];
			$row   = $row + array_filter(
				array(
					'set'    => $style['base'] ?? array(),
					'views'  => array_intersect_key( $style, SNN_Style::view_widths() ),
					'states' => $style['states'] ?? array(),
					'css'    => $style['css'] ?? '',
				)
			);
			$row['pages'] = (object) array_slice( $pages, 0, 30, true );
		}
		$out[] = $row;
	}
	$missing = $names ? array_values( array_diff( $names, array_column( $out, 'name' ) ) ) : array();
	return array( 'classes' => $out ) + ( $missing ? array( 'not_found' => $missing ) : array() );
}

function snn_native_save_classes( array $input ) {
	$store  = SNN_Global_Classes::get();
	$errors = array();
	$done   = array();
	$index  = array();
	foreach ( $store['classes'] as $i => $class ) {
		$index[ $class['name'] ] = $i;
	}
	$cats  = array_column( $store['categories'], 'id', 'name' );
	$views = array_keys( SNN_Style::view_widths() );
	$keys  = array_merge( array( 'name', 'rename', 'category', 'set', 'views', 'hover', 'states', 'css' ), $views );

	foreach ( array_values( (array) ( $input['classes'] ?? array() ) ) as $n => $row ) {
		$at   = 'classes[' . $n . ']';
		$row  = is_array( $row ) ? $row : array();
		$name = SNN_Global_Classes::clean_name( $row['name'] ?? '' );
		if ( '' === $name ) {
			$errors[] = $at . '.name: letters, digits, - and _, not starting with ' . implode( ' ', SNN_Global_Classes::RESERVED );
			continue;
		}
		$at .= ' .' . $name;
		foreach ( array_diff( array_keys( $row ), $keys ) as $key ) {
			$errors[] = $at . '.' . $key . ': unknown here. Style settings go in "set"';
		}
		$new   = ! isset( $index[ $name ] );
		$class = $new ? array( 'id' => SNN_Global_Classes::new_id( array_flip( array_column( $store['classes'], 'id' ) ) ), 'name' => $name, 'category' => '', 'locked' => false, 'style' => array() ) : $store['classes'][ $index[ $name ] ];
		if ( ! empty( $class['locked'] ) ) {
			$errors[] = $at . ': is locked by the user';
			continue;
		}
		if ( ! empty( $row['rename'] ) ) {
			$to = SNN_Global_Classes::clean_name( $row['rename'] );
			if ( '' === $to || ( $to !== $name && isset( $index[ $to ] ) ) ) {
				$errors[] = $at . '.rename: "' . ( is_scalar( $row['rename'] ) ? $row['rename'] : '' ) . '" is not allowed or taken';
			} else {
				$class['name'] = $to;
			}
		}
		if ( isset( $row['category'] ) ) {
			$cat = mb_substr( sanitize_text_field( (string) $row['category'] ), 0, 60 );
			if ( '' !== $cat && ! isset( $cats[ $cat ] ) ) {
				$cats[ $cat ]          = SNN_Global_Classes::new_id( array_flip( array_values( $cats ) ) );
				$store['categories'][] = array( 'id' => $cats[ $cat ], 'name' => $cat );
			}
			$class['category'] = '' === $cat ? '' : $cats[ $cat ];
		}
		$change = array();
		if ( isset( $row['set'] ) ) {
			$change['base'] = (array) $row['set'];
		}
		foreach ( (array) ( $row['views'] ?? array() ) as $view => $values ) {
			$change[ $view ] = $values;
		}
		foreach ( $views as $view ) {
			if ( isset( $row[ $view ] ) ) {
				$change[ $view ] = $row[ $view ];
			}
		}
		if ( array_key_exists( 'css', $row ) ) {
			$change['css'] = $row['css'];
		}
		$states = (array) ( $row['states'] ?? array() );
		if ( isset( $row['hover'] ) ) {
			$states['hover'] = SNN_Native_Tree::state_layer( (array) $row['hover'] ) + (array) ( $states['hover'] ?? array() );
		}
		$had    = (array) ( $class['style']['states'] ?? array() );
		$style  = $class['style'];
		unset( $style['states'] );
		$style  = SNN_Native_Tree::lay_layer( $style, $change );
		$had    = SNN_Native_Tree::lay_states( $had, $states );
		if ( $had ) {
			$style['states'] = $had;
		}
		$errors = array_merge( $errors, SNN_Native_Check::layer_errors( $style, $at, true ) );
		$diff   = SNN_Global_Classes::style_diff( SNN_Global_Classes::clean_style( $class['style'] ), SNN_Global_Classes::clean_style( $style ) );
		$class['style'] = $style;
		if ( $new ) {
			$index[ $name ]     = count( $store['classes'] );
			$store['classes'][] = $class;
			$done[]             = 'made .' . $class['name'];
		} else {
			$store['classes'][ $index[ $name ] ] = $class;
			$done[] = 'changed .' . $class['name'] . ( $diff ? ': ' . implode( ', ', $diff ) : '' );
		}
		if ( $class['name'] !== $name ) {
			$index[ $class['name'] ] = $index[ $name ];
			unset( $index[ $name ] );
		}
	}

	foreach ( (array) ( $input['trash'] ?? array() ) as $name ) {
		$name = ltrim( trim( (string) $name ), '.' );
		if ( ! isset( $index[ $name ] ) ) {
			$errors[] = 'trash: no class "' . $name . '"';
			continue;
		}
		$class = $store['classes'][ $index[ $name ] ];
		if ( ! empty( $class['locked'] ) ) {
			$errors[] = 'trash: .' . $name . ' is locked by the user';
			continue;
		}
		$store['trash'][] = array( 'class' => $class, 'deleted' => time(), 'user' => get_current_user_id() );
		unset( $store['classes'][ $index[ $name ] ], $index[ $name ] );
		$done[] = 'moved .' . $name . ' to the trash';
	}
	$store['classes'] = array_values( $store['classes'] );
	if ( count( $store['classes'] ) > SNN_Global_Classes::MAX_CLASSES ) {
		$errors[] = 'more than ' . SNN_Global_Classes::MAX_CLASSES . ' classes';
	}
	if ( ! $errors && ! $done ) {
		$errors[] = 'classes or trash is needed';
	}
	if ( $errors ) {
		return SNN_Native_Check::fail( $errors );
	}
	if ( ! empty( $input['dry_run'] ) ) {
		return array( 'saved' => false, 'dry_run' => true, 'done' => $done );
	}
	$saved = SNN_Global_Classes::save( $store );
	$ok    = count( $saved['classes'] ) === count( $store['classes'] );
	return $ok ? array( 'saved' => true, 'done' => $done, 'classes' => count( $saved['classes'] ) ) + snn_native_undo_version() : new WP_Error( 'snn_native_classes', 'The classes could not be saved.' );
}

/* ----------------------------------------------------------------------
 * Design history
 * ------------------------------------------------------------------- */

/** For the answer of a design change: the version to restore to undo it. */
function snn_native_undo_version() {
	$undo = SNN_Design_History::record();
	return $undo ? array( 'undo_version' => $undo ) : array();
}

function snn_native_design_history( array $input ) {
	if ( empty( $input['version'] ) ) {
		return array( 'versions' => SNN_Design_History::items( (int) ( $input['limit'] ?? 20 ), ! empty( $input['steps'] ) ) );
	}
	$plan = SNN_Design_History::preview( (int) $input['version'], $input['parts'] ?? array() );
	return is_wp_error( $plan ) ? $plan : array( 'version' => (int) $input['version'] ) + $plan;
}

function snn_native_restore_design( array $input ) {
	$id   = (int) $input['version'];
	$plan = SNN_Design_History::preview( $id, $input['parts'] ?? array() );
	if ( is_wp_error( $plan ) ) {
		return $plan;
	}
	if ( ! empty( $input['dry_run'] ) ) {
		return array( 'saved' => false, 'dry_run' => true ) + $plan;
	}
	if ( $plan['warnings'] && empty( $input['accept_warnings'] ) ) {
		return new WP_Error( 'snn_history_in_use', "Nothing was changed. Going back would break things in use:\n- " . implode( "\n- ", $plan['warnings'] ) . "\nTell the user. Send accept_warnings: true if they agree, or choose parts.", array( 'status' => 409 ) );
	}
	$done = SNN_Design_History::restore( $id, $input['parts'] ?? array() );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	$out = array( 'saved' => $done['restored'], 'changes' => $done['changes'], 'warnings' => $done['warnings'] );
	return $done['restored'] ? $out + array( 'undo_version' => $done['undo'] ) : $out + array( 'note' => 'Nothing changed: the design already is like this version.' );
}

function snn_native_name_design( array $input ) {
	$id = SNN_Design_History::name_now( (string) $input['name'] );
	return is_wp_error( $id ) ? $id : array( 'saved' => true, 'version' => $id, 'name' => trim( sanitize_text_field( $input['name'] ) ) );
}

/* ----------------------------------------------------------------------
 * Site settings
 * ------------------------------------------------------------------- */

function snn_native_site_settings() {
	$static = 'page' === get_option( 'show_on_front' );
	return array(
		'title'      => (string) get_option( 'blogname' ),
		'tagline'    => (string) get_option( 'blogdescription' ),
		'front_page' => $static ? (int) get_option( 'page_on_front' ) : 0,
		'posts_page' => $static ? (int) get_option( 'page_for_posts' ) : 0,
		'logo'       => (int) get_option( 'site_logo' ),
		'site_icon'  => (int) get_option( 'site_icon' ),
	);
}

function snn_native_update_site_settings( array $input ) {
	$before = snn_native_site_settings();
	$given  = array_intersect_key( $input, $before );
	$errors = array();
	foreach ( array_diff( array_keys( $input ), array_keys( $before ) ) as $key ) {
		$errors[] = $key . ': unknown. Use ' . implode( ', ', array_keys( $before ) );
	}
	if ( ! $input ) {
		$errors[] = 'send at least one of ' . implode( ', ', array_keys( $before ) );
	}
	if ( isset( $given['title'] ) && '' === trim( sanitize_text_field( $given['title'] ) ) ) {
		$errors[] = 'title: may not be empty';
	}
	foreach ( array( 'front_page', 'posts_page' ) as $key ) {
		$id = (int) ( $given[ $key ] ?? 0 );
		if ( $id && ( 'page' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) ) {
			$errors[] = $key . ': ' . $id . ' is not a published page';
		}
	}
	$after = $given + $before;
	if ( $after['front_page'] && (int) $after['front_page'] === (int) $after['posts_page'] ) {
		$errors[] = 'front_page and posts_page: must be two different pages';
	}
	if ( ! empty( $given['posts_page'] ) && ! $after['front_page'] ) {
		$errors[] = 'posts_page: needs a front_page too. Without one the start page shows the posts';
	}
	foreach ( array( 'logo', 'site_icon' ) as $key ) {
		if ( ! empty( $given[ $key ] ) && ! wp_attachment_is_image( (int) $given[ $key ] ) ) {
			$errors[] = $key . ': ' . (int) $given[ $key ] . ' is not an image in the media library';
		}
	}
	if ( $errors ) {
		return SNN_Native_Check::fail( $errors );
	}
	if ( isset( $given['title'] ) ) {
		update_option( 'blogname', sanitize_text_field( $given['title'] ) );
	}
	if ( isset( $given['tagline'] ) ) {
		update_option( 'blogdescription', sanitize_text_field( $given['tagline'] ) );
	}
	if ( isset( $given['front_page'] ) || isset( $given['posts_page'] ) ) {
		update_option( 'page_on_front', (int) $after['front_page'] );
		update_option( 'page_for_posts', $after['front_page'] ? (int) $after['posts_page'] : 0 );
		update_option( 'show_on_front', $after['front_page'] ? 'page' : 'posts' );
	}
	if ( isset( $given['logo'] ) ) {
		$given['logo'] ? update_option( 'site_logo', (int) $given['logo'] ) : delete_option( 'site_logo' );
	}
	if ( isset( $given['site_icon'] ) ) {
		$given['site_icon'] ? update_option( 'site_icon', (int) $given['site_icon'] ) : delete_option( 'site_icon' );
	}
	$now = snn_native_site_settings();
	return array( 'saved' => $now !== $before, 'settings' => $now, 'before' => array_diff_assoc( $before, $now ) );
}

/* ----------------------------------------------------------------------
 * Templates
 * ------------------------------------------------------------------- */

function snn_native_list_templates( array $input = array() ) {
	$out = array();
	foreach ( array( 'template' => 'wp_template', 'part' => 'wp_template_part' ) as $kind => $type ) {
		foreach ( get_block_templates( array(), $type ) as $t ) {
			$row = array( 'kind' => $kind, 'slug' => $t->slug, 'title' => $t->title, 'from' => $t->wp_id ? 'edited on this site' : ( 'plugin' === $t->source ? 'plugin' : 'theme file' ) );
			if ( $t->wp_id ) {
				$row['post_id'] = (int) $t->wp_id;
			}
			if ( 'part' === $kind ) {
				$row['area'] = $t->area;
			}
			$out[] = $row;
		}
	}
	return array( 'templates' => $out, 'note' => 'A theme file becomes editable with snn/open-template.' );
}

function snn_native_open_template( array $input ) {
	$slug = sanitize_title( $input['slug'] ?? '' );
	$part = 'part' === ( $input['kind'] ?? 'template' );
	$type = $part ? 'wp_template_part' : 'wp_template';
	if ( '' === $slug ) {
		return new WP_Error( 'snn_native_slug', 'slug is needed.', array( 'status' => 400 ) );
	}
	$errors = array();
	$blocks = isset( $input['blocks'] ) ? SNN_Native_Tree::to_blocks( $input['blocks'], $errors ) : null;
	$errors = array_merge( $errors, SNN_Native_Tree::structure_errors( (array) $blocks ) );
	if ( $errors ) {
		return SNN_Native_Check::fail( $errors );
	}
	$found = get_block_template( get_stylesheet() . '//' . $slug, $type );
	$made  = false;
	if ( $found && $found->wp_id ) {
		$id = (int) $found->wp_id;
		if ( null !== $blocks ) {
			return new WP_Error( 'snn_native_exists', sprintf( 'This template is on the site already (post_id %d). Change it with snn/edit-page, or replace it with snn/build-page.', $id ), array( 'status' => 409 ) );
		}
	} else {
		$content = null !== $blocks ? serialize_blocks( $blocks ) : ( $found ? $found->content : '' );
		$terms   = array( 'wp_theme' => get_stylesheet() );
		if ( $part ) {
			$terms['wp_template_part_area'] = $found ? $found->area : ( $input['area'] ?? ( in_array( $slug, array( 'header', 'footer' ), true ) ? $slug : 'uncategorized' ) );
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'post_name'    => $slug,
					'post_title'   => sanitize_text_field( $input['title'] ?? ( $found ? $found->title : ucfirst( str_replace( '-', ' ', $slug ) ) ) ),
					'post_content' => $content,
					'tax_input'    => $terms,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		foreach ( $terms as $tax => $term ) {
			wp_set_object_terms( $id, $term, $tax );
		}
		$made = true;
	}
	$post = get_post( $id );
	return array(
		'post_id' => (int) $id,
		'kind'    => $part ? 'part' : 'template',
		'slug'    => $slug,
		'created' => $made,
		'digest'  => SNN_Native_Page::digest( $post->post_content ),
		'outline' => SNN_Native_Tree::outline( SNN_Native_Page::blocks( $post->post_content ) ),
	);
}

/* ----------------------------------------------------------------------
 * Media
 * ------------------------------------------------------------------- */

function snn_native_upload_media( array $input ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$url  = trim( (string) ( $input['url'] ?? '' ) );
	$name = sanitize_file_name( (string) ( $input['filename'] ?? '' ) );
	if ( '' !== $url ) {
		// download_url() refuses addresses inside the server's own network.
		if ( ! preg_match( '#^https?://#i', $url ) || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'snn_native_url', 'url must be a public http or https address.', array( 'status' => 400 ) );
		}
		$tmp = download_url( $url, 30 );
		if ( '' === $name ) {
			$name = sanitize_file_name( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		}
	} elseif ( ! empty( $input['base64'] ) && '' !== $name ) {
		$bytes = base64_decode( preg_replace( '#^data:[^,]*,#', '', (string) $input['base64'] ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( false === $bytes || '' === $bytes ) {
			return new WP_Error( 'snn_native_base64', 'base64 is not valid.', array( 'status' => 400 ) );
		}
		$tmp = wp_tempnam( $name );
		file_put_contents( $tmp, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	} else {
		return new WP_Error( 'snn_native_source', 'Send url, or base64 with filename.', array( 'status' => 400 ) );
	}
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	if ( filesize( $tmp ) > wp_max_upload_size() ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'snn_native_size', 'The file is larger than this site allows (' . size_format( wp_max_upload_size() ) . ').', array( 'status' => 413 ) );
	}
	if ( '' === pathinfo( $name, PATHINFO_EXTENSION ) ) {
		$mime = wp_get_image_mime( $tmp );
		$ext  = $mime ? ( array_search( $mime, array( 'jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif' ), true ) ) : '';
		$name = ( '' === $name ? 'image' : $name ) . ( $ext ? '.' . $ext : '' );
	}
	$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), 0, isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : null );
	if ( is_wp_error( $id ) ) {
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		return $id;
	}
	if ( isset( $input['alt'] ) ) {
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $input['alt'] ) ) );
	}
	$meta = wp_get_attachment_metadata( $id );
	return array( 'id' => $id, 'url' => wp_get_attachment_url( $id ), 'type' => get_post_mime_type( $id ), 'width' => $meta['width'] ?? null, 'height' => $meta['height'] ?? null );
}

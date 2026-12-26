<?php
/**
 * What an agent reads before it builds: the guide with the state of this site (snn/start-here), and the description of
 * the blocks by topic (snn/get-block-schema). Both are made from the code (the block classes, the style table, the
 * catalogs), so a new block or setting is in them without a change here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The topics of the schema, with what each one answers. */
function snn_native_topics() {
	return array(
		'styles'       => 'every style setting, the CSS it writes and what it takes',
		'responsive'   => 'the screen sizes of this site and how values fall from wide to narrow',
		'states'       => 'hover, focus and other states; states by class or by selector',
		'loop'         => 'show a block once for each post (query)',
		'conditions'   => 'show a block only when something is true',
		'interactions' => 'click, hover, scroll and other triggers, and what they do',
		'animations'   => 'GSAP animations with scroll trigger',
		'dynamic'      => 'tags such as {the_title}, filled in when the page is shown',
		'icons'        => 'the icon libraries; send search to find a name',
		'templates'    => 'headers, footers and templates: how to make them',
	);
}

/** The short list: the blocks and what only they have. */
function snn_native_blocks_overview() {
	$out    = array();
	$common = array_keys( SNN_Blocks::shared_attribute_schema() );
	foreach ( SNN_Blocks::definitions() as $name => $def ) {
		$own   = array_diff( array_keys( SNN_Blocks::own_attributes( $name ) ), $common );
		$entry = array(
			'title' => $def['title'],
			'tags'  => $def['tags'],
			'tag'   => $def['tag'],
			'holds' => empty( $def['supports']['children'] ) ? 'no blocks' : 'blocks',
			'own'   => array_values( $own ),
		);
		if ( isset( SNN_Native_Tree::TEXT_KEY[ $name ] ) ) {
			$entry['text_is'] = SNN_Native_Tree::TEXT_KEY[ $name ];
		}
		$layout = array_filter( $def['layout'] );
		if ( 'block' !== ( $layout['display'] ?? 'block' ) ) {
			$entry['starts_as'] = $layout;
		}
		foreach ( array( 'parent', 'ancestor', 'allowedBlocks' ) as $key ) {
			if ( ! empty( $def[ $key ] ) ) {
				$entry[ $key ] = $def[ $key ];
			}
		}
		$out[ SNN_Native_Tree::short_name( $name ) ] = $entry;
	}
	return $out;
}

/** One block in full: its own settings with type and default. */
function snn_native_block_detail( $name ) {
	$def = SNN_Blocks::definitions()[ $name ];
	$own = array();
	foreach ( SNN_Blocks::own_attributes( $name ) as $key => $spec ) {
		$own[ $key ] = array( 'type' => $spec['type'], 'default' => $spec['default'] );
	}
	$constants = array(
		'snn/button' => array( 'iconPosition' => SNN_Button_Block::ICON_POSITION ),
		'snn/image'  => array( 'captionType' => SNN_Image_Block::CAPTION, 'loading' => SNN_Image_Block::LOADING, 'linkTo' => SNN_Image_Block::LINK ),
	);
	foreach ( $constants[ $name ] ?? array() as $key => $values ) {
		$own[ $key ]['one_of'] = $values;
	}
	$out = snn_native_blocks_overview()[ SNN_Native_Tree::short_name( $name ) ];
	$out['own'] = (object) $own;
	$out['also'] = 'Every block takes the style settings (topic styles), cssClasses, customCss (%root% is the block), customAttributes [{"name":"data-x","value":"1"}], conditions, interactions, gsapTweens and query.';
	$notes = array(
		'snn/image'   => 'width, height and objectFit set the box. To fill the box with the picture set stretch: true (with objectFit: cover), or use pictureAspectRatio. imageId for the library, imageDynamic for {the_post_thumbnail_url:large}, imageCustomUrl for an address. A picture needs altText or altDecorative: true.',
		'snn/text'    => 'content takes strong, em, a, br, span and more. Headings and paragraphs keep the margins of the browser; in a box with gap set margin: "0". A list: div with tag ul, and text with tag li.',
		'snn/button'  => 'With linkUrl it is a link. Without, use tag button and interactions. An icon is centred beside the text with a small space (alignItems, iconGap); iconPosition left or right.',
		'snn/section' => 'Full width. Put the padding here and a container inside.',
		'snn/code'    => 'The last choice: forms, embeds, video. code, cssCode, jsCode.',
	);
	if ( isset( $notes[ $name ] ) ) {
		$out['note'] = $notes[ $name ];
	}
	if ( ! empty( $def['starter'] ) ) {
		$out['look'] = 'A block made here has no look of its own. In the editor a new one starts with: ' . wp_json_encode( $def['starter'], JSON_UNESCAPED_SLASHES );
	}
	return $out;
}

/** One topic. */
function snn_native_topic( $topic, $search = '' ) {
	switch ( $topic ) {
		case 'styles':
			$groups = array();
			foreach ( SNN_Style_Props::TABLE as $key => $row ) {
				if ( '' !== $search && false === stripos( $key . ' ' . $row[0], $search ) ) {
					continue;
				}
				$groups[ $key ] = ( $row[0] ? $row[0] . ' | ' : '' ) . ( empty( $row[2] ) ? $row[1] : implode( ', ', $row[2] ) );
			}
			$kinds = array();
			foreach ( SNN_Style_Props::TABLE as $row ) {
				if ( empty( $row[2] ) ) {
					$kinds[ $row[1] ] = SNN_Native_Check::describe( $row );
				}
			}
			return array(
				'short'    => 'padding and margin may be written short in set: "24px 32px".',
				'settings' => $groups,
				'kinds'    => $kinds,
				'notes'    => array(
					'maxWidth centres the box too; set maxWidthOff on a smaller screen to lift it.',
					'Box shadow: boxShadowX, boxShadowY, boxShadowBlur, boxShadowSpread, boxShadowColor. Border: borderWidth, borderStyle and borderColor together.',
					'Gradient: gradientApply (background, overlay, text, mask), gradientType, gradientAngle, gradientStops.',
					'What no setting covers goes in css on the block or class: "%root%{...} %root% a{...}".',
				),
			);
		case 'responsive':
			return array(
				'screens' => SNN_Style::view_widths(),
				'how'     => 'The number is the widest width in px a screen covers. set is every width; tablet, mobile and views {"bp-x":{}} change single style settings below it. A screen that sets nothing takes the wider screen\'s value.',
				'example' => array( 'block' => 'div', 'set' => array( 'display' => 'grid', 'gridColumns' => '3', 'gap' => '24px' ), 'tablet' => array( 'gridColumns' => '2' ), 'mobile' => array( 'gridColumns' => '1' ) ),
			);
		case 'states':
			return array(
				'states'  => SNN_Style::STATES,
				'how'     => 'hover: {...} is short for states: {"hover": {"base": {...}}}. A state may also have its screens and css. Set transitionProperty and transitionDuration on the block itself.',
				'class'   => 'On a block: "class:is-open": {"on": "self|parent|ancestor", "base": {...}} applies while that class is there (interactions switch classes).',
				'sel'     => 'On a block: "sel:& > svg", "sel:&::after" (with "content"), "sel:&:nth-child(3n)". & is the block.',
				'example' => array( 'hover' => array( 'backgroundColor' => 'var(--accent-dark)' ), 'states' => array( 'sel:&::after' => array( 'content' => '→', 'base' => array( 'marginLeft' => '8px' ) ) ) ),
			);
		case 'loop':
			$types = array_column( SNN_Query_Loop::post_type_options(), 'value' );
			return array(
				'how'        => 'Put query on a section, container or div: the block and everything in it is printed once for each post. Inside, use dynamic tags. The box around it carries the grid.',
				'settings'   => SNN_Query_Loop::defaults(),
				'post_types' => $types,
				'orderBy'    => array_column( SNN_Query_Loop::order_by_options(), 'value' ),
				'taxonomies' => array_column( SNN_Query_Loop::taxonomy_options(), 'value' ),
				'fields'     => 'source: "field" with field: "post:name" repeats for each row, picture or related post of a custom field. orderBy: "field" with orderField sorts posts by one. See snn/get-fields.',
				'notes'      => array( 'isMain: true uses the query of the page itself (blog, archive, search templates).', 'termsInclude and termsExclude take term IDs of taxonomy.' ),
				'example'    => array(
					'block'    => 'div',
					'set'      => array( 'display' => 'grid', 'gridColumns' => '3', 'gap' => '24px' ),
					'children' => array(
						array(
							'block'    => 'div',
							'tag'      => 'a',
							'set'      => array( 'linkUrl' => '{the_permalink}', 'query' => array( 'postType' => 'post', 'perPage' => '6' ) ),
							'children' => array(
								array( 'block' => 'image', 'set' => array( 'imageDynamic' => '{the_post_thumbnail_url:large}', 'altText' => '{featured_image_alt}' ) ),
								array( 'block' => 'text', 'tag' => 'h3', 'text' => '{the_title}' ),
							),
						),
					),
				),
			);
		case 'conditions':
			$list = array();
			foreach ( SNN_Block_Tools::catalog() as $key => $def ) {
				$list[ $key ] = $def['label'] . ' | ' . implode( ' ', array_keys( $def['compare'] ) ) . ' | ' . $def['value'] . ( empty( $def['left'] ) ? '' : ' | dynamic: ' . ( is_string( $def['left'] ) ? $def['left'] : 'dynamic tag' ) );
			}
			return array(
				'how'        => 'conditions is a list of sets. All conditions of a set must hold; one set that holds is enough.',
				'conditions' => $list,
				'page_types' => array_keys( SNN_Block_Tools::page_types() ),
				'example'    => array( 'conditions' => array( array( array( 'key' => 'user_logged_in', 'compare' => '==', 'value' => '1' ) ) ) ),
			);
		case 'interactions':
			return array(
				'triggers'   => SNN_Block_Tools::trigger_labels(),
				'actions'    => SNN_Block_Tools::action_labels(),
				'animations' => array_keys( SNN_Block_Tools::animation_types() ),
				'how'        => 'interactions: a list of {trigger, action, target, value}. target: self, the id of a block, or .class for all with that class. value: the class names, the animation, or the value of an attribute.',
				'fields'     => array(
					'setClass'       => 'value: all classes of the group, pick: the one to set',
					'show, hide, toggle' => 'show and hide the target. A target that starts hidden (an answer, a menu) has css_classes: "snn-is-hidden", not display: none. Screen readers hear open or closed by themselves',
					'toggleClass'    => 'state (with trigger click): ' . implode( ' or ', SNN_Block_Tools::TOGGLE_STATES ) . ', so screen readers hear it',
					'startAnimation' => 'duration and delay in ms',
					'setAttribute'   => 'attr, value',
					'storage'        => 'store: local or session, key, value',
					'scroll'         => 'offset: 300px, 50% or 20vh; dir: down or up; repeat: true for every time',
					'interval'       => 'every, in ms',
					'if'             => 'only when browser storage says so: {store, key, compare, value}',
				),
				'example'    => array(
					'block'        => 'button',
					'tag'          => 'button',
					'text'         => 'Menu',
					'set'          => array( 'interactions' => array( array( 'trigger' => 'click', 'action' => 'toggleClass', 'target' => 'main-menu', 'value' => 'is-open', 'state' => SNN_Block_Tools::TOGGLE_STATES[0] ) ) ),
				),
				'then'       => 'On the block main-menu: states {"class:is-open": {"on": "self", "base": {"display": "flex"}}}.',
			);
		case 'animations':
			return array(
				'on'       => SNN_Animation::enabled(),
				'note'     => SNN_Animation::enabled() ? '' : 'GSAP is off on this site (SNN Settings > Interactions and Animations). Interactions with startAnimation work without it.',
				'how'      => 'gsapTweens: a list of {start, duration, ease, target, stagger, split, from, to} in seconds; a screen may have its own values under tablet or mobile. gsapScroll: when it plays.',
				'target'   => 'self, children, or a CSS selector',
				'split'    => array_values( array_filter( SNN_Animation::SPLITS ) ),
				'eases'    => SNN_Animation::EASES,
				'values'   => array_merge( SNN_Animation::BASE_PROPS, SNN_Animation::MORE_PROPS ),
				'scroll'   => SNN_Animation::clean_scroll( array() ),
				'example'  => array( 'gsapTweens' => array( array( 'duration' => 0.8, 'target' => 'children', 'stagger' => 0.1, 'from' => array( 'y' => 40, 'opacity' => 0 ) ) ), 'gsapScroll' => array( 'start' => 'top 80%', 'once' => true ) ),
			);
		case 'dynamic':
			$tags = array();
			$own = array_map( fn( $t ) => array( $t['group'], $t['label'], $t['hint'] ), SNN_Dynamic_Data::custom() );
			foreach ( SNN_Dynamic_Data::tags() + $own as $key => $tag ) {
				if ( '' === $search || false !== stripos( $key . ' ' . $tag[1], $search ) ) {
					$tags[ $tag[0] ][ $key ] = $tag[1] . ( empty( $tag[2] ) ? '' : ' (after a colon: ' . $tag[2] . ')' );
				}
			}
			return array(
				'how'  => 'Write {tag} or {tag:value} in a text, a link, an image (imageDynamic) or a condition. cf_ is followed by the field name: {cf_price}.',
				'tags' => $tags,
				'options' => SNN_Tag_Options::guide(),
				'example' => "{cf_stock @is:0 @then:'Sold out' @else:'{cf_stock} left'}",
			);
		case 'icons':
			$found = array();
			foreach ( SNN_Native_Check::icons() as $library => $names ) {
				$hits = '' === $search ? array_slice( $names, 0, 5 ) : array_values( array_filter( $names, function ( $n ) use ( $search ) {
					return false !== strpos( $n, strtolower( $search ) );
				} ) );
				if ( $hits ) {
					$found[ $library ] = array_slice( $hits, 0, 40 );
				}
			}
			return array(
				'how'   => 'icon: {"library": "fontawesome-solid", "name": "fa-star"} or {"library": "svg", "svg": "<svg ...>"}. iconSize and iconColor are style settings.',
				'names' => (object) $found,
				'note'  => '' === $search ? 'A few of each. Send search, for example "arrow".' : '',
			);
		case 'templates':
			return array(
				'how'      => 'snn/list-templates shows what there is. snn/open-template makes one editable (or creates it) and returns its id; read and change it with snn/get-page and snn/edit-page like any page.',
				'content'  => 'The place of the page itself is {"block": "core/post-content"}.',
				'parts'    => 'A header is a template part: open-template with kind "part", slug "header", area "header". Show it in a template with {"block": "core/template-part", "set": {"slug": "header", "tagName": "header"}}.',
				'names'    => array( 'index' => 'fallback for everything', 'front-page' => 'start page', 'home' => 'blog list', 'page' => 'pages', 'single' => 'posts', 'archive' => 'categories, tags, dates', 'search' => 'search results', '404' => 'not found', 'single-{post_type}' => 'one content type', 'archive-{post_type}' => 'its list' ),
			);
	}
	return null;
}

/** The guide and the state of the site. */
function snn_native_start_here() {
	$styles  = SNN_Global_Styles::get_values();
	$classes = SNN_Global_Classes::get()['classes'];
	$names   = array_column( $classes, 'name' );
	return array(
		'guide' => array(
			'You build with the site\'s own blocks and settings, not with HTML. Everything you make can be changed later by hand in the editor.',
			'1. Look: this answer, then snn/get-page for a page that exists.',
			'2. Brand first: colors, variables and fonts (snn/update-global-styles with set_colors and set_variables, snn/install-font). Use them as var(--name) everywhere.',
			'3. Classes for what repeats (button, card, section head): snn/save-classes. One-off values go in "set" on the block.',
			'4. Build: snn/build-page with blocks. Usual shape: section > container > content. Section is full width and has the padding; container is centred.',
			'Ready sections: snn/list-patterns and snn/insert-pattern are a quick, checked start; change them afterwards like any block. A whole look in one call: snn/apply-design.',
			'5. Change: snn/edit-page with operations by block id. Never send a whole page again to change one thing.',
			'Mind: headings and paragraphs keep the margins of the browser. In a box with gap set margin: "0" on them, best in their class. A picture fills its box with stretch: true.',
			'6. Give every section a name, use one h1, real headings in order, and alt texts. Set tablet and mobile where a grid or a large size needs it.',
			'7. Parts used on many pages: a component (snn/create-component). Header, footer and templates: topic templates.',
			'8. If no setting fits: css on the block or class. If no block fits (a form, a video, an embed): the code block, as the last choice.',
			'Content with a fixed shape (events, people, products of your own): a post type with its taxonomy (snn/get-content-types, snn/save-post-type, snn/save-taxonomy) and custom fields. snn/get-fields shows them and how to use them in blocks, snn/save-field-group makes them, snn/set-field-values fills them in.',
			'Links inside the site: {site_url}/about/ (right in a subfolder too). Start page, blog page, site name, tagline and icon: snn/update-site-settings. To trash a page: snn/update-post-metadata with status trash.',
			'A write that has a mistake saves nothing and lists every problem. dry_run: true checks without saving. Each page write returns undo_revision for snn/undo-page. Each design write (classes, global styles, fonts) returns undo_version for snn/restore-design.',
			'Classes and global styles change the whole site. Before a big change, name the design with snn/name-design. snn/design-history lists earlier versions. Settings have a history too: snn/settings-history and snn/restore-settings.',
			'Settings of the website (security, redirects, mail, roles, cookies, SEO, admin design, snippets, languages …): snn/get-settings lists the areas, snn/save-settings changes one. Keys and passwords are entered by a person: give the address of the page, never ask for them in the chat. When a change answers with a warning, tell the user what it says before you accept it.',
		),
		'node'  => array(
			'block' => 'section', 'name' => 'Hero', 'classes' => array( 'hero' ), 'set' => array( 'padding' => '96px 24px' ), 'mobile' => array( 'padding' => '48px 20px' ),
			'children' => array( array( 'block' => 'container', 'set' => array( 'gap' => '20px' ), 'children' => array( array( 'block' => 'text', 'tag' => 'h1', 'text' => 'Hello <em>world</em>' ), array( 'block' => 'button', 'text' => 'Start', 'set' => array( 'linkUrl' => '{site_url}/start/' ), 'hover' => array( 'opacity' => '80' ) ) ) ) ),
		),
		'blocks' => snn_native_blocks_overview(),
		'topics' => snn_native_topics(),
		'site'   => array(
			'title'      => get_bloginfo( 'name' ),
			'tagline'    => get_bloginfo( 'description' ),
			'url'        => home_url( '/' ),
			'front_page' => snn_native_site_settings()['front_page'],
			'posts_page' => snn_native_site_settings()['posts_page'],
			'language'   => get_bloginfo( 'language' ),
			'colors'     => array_column( $styles['colors'], 'color', 'slug' ),
			'dark_mode'  => $styles['dark_mode'],
			'fonts'      => array_map( function ( $f ) {
				return 'var(--font-' . $f['slug'] . ')';
			}, $styles['fonts'] ),
			'variables'  => array_slice( array_column( $styles['variables'], 'value', 'name' ), 0, 80, true ),
			'headings'   => $styles['typography']['headings'],
			'screens'    => SNN_Style::view_widths(),
			'classes'    => array_slice( $names, 0, 150 ),
			'class_count' => count( $names ),
			'components' => array_map( function ( $p ) {
				return array( 'id' => $p->ID, 'title' => $p->post_title );
			}, get_posts( array( 'post_type' => SNN_Components::POST_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 50 ) ) ),
			'gsap'       => SNN_Animation::enabled(),
		),
	);
}

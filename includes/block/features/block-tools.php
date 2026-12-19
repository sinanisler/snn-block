<?php
/**
 * Block tools for our layout blocks, as Bricks has them on every element:
 *
 *   Conditions    the block shows only when its conditions hold. Sets are alternatives (any set may hold);
 *                 the conditions inside a set must all hold. Checked here, when the page is rendered.
 *   Interactions  when a trigger happens (a click, hover, the viewport, the page loading), an action runs on
 *                 the block or on the element with a CSS ID. Start animation plays one of the normal animations
 *                 (fade in, slide, zoom and so on), as Bricks does. The front end script is assets/interactions.js.
 *
 * The GSAP animations are a separate panel (the Animations icon, see animation.php), on when the GSAP setting is on.
 *
 * The editor side is assets/block-tools.js (the panel's parts) and the panel itself is assets/layout-blocks.js.
 * The catalogs below are the single list both sides use: the editor reads them through editor_data().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Block_Tools {

	const MAX_SETS         = 10;
	const MAX_CONDITIONS   = 10;
	const MAX_INTERACTIONS = 20;

	/** Start animation: the default duration, and the longest duration or delay, in milliseconds. */
	const ANIMATION_MS     = 1000;
	const ANIMATION_MAX_MS = 10000;

	const TRIGGERS      = array( 'click', 'dblclick', 'mouseenter', 'mouseleave', 'focus', 'blur', 'enterView', 'leaveView', 'scroll', 'mouseleaveWindow', 'formSubmit', 'formChange', 'formInput', 'pageLoad', 'interval' );
	const ACTIONS       = array( 'show', 'hide', 'toggle', 'toggleClass', 'addClass', 'removeClass', 'setClass', 'nextClass', 'prevClass', 'setAttribute', 'removeAttribute', 'toggleAttribute', 'storageSet', 'storageRemove', 'storageIncrement', 'focusElement', 'scrollTo', 'startAnimation' );
	/** The attribute actions: their name is in attr, Set also has a value. */
	const ATTR_ACTIONS    = array( 'setAttribute', 'removeAttribute', 'toggleAttribute' );
	/** The browser storage actions: store (local or session), key, and for Set a value. */
	const STORAGE_ACTIONS = array( 'storageSet', 'storageRemove', 'storageIncrement' );
	/** The checks of "Only if" (browser storage). */
	const STORAGE_CHECKS  = array( 'exists', 'missing', '==', '!=', '<', '>' );
	/** Browser scroll: fire when the page passes this point (px, %, vh), going down or up. */
	const SCROLL_RE       = '/^\d{1,5}(px|%|vh)?$/';
	/** How a Toggle class click is announced to screen readers; not set: front/interactions.js reads it from the class name. */
	const TOGGLE_STATES = array( 'expanded', 'pressed', 'none' );
	const CLASS_ACTIONS = array( 'toggleClass', 'addClass', 'removeClass', 'setClass', 'nextClass', 'prevClass' );
	/** The class actions whose value is a group of classes, of which the target keeps one. */
	const GROUP_ACTIONS = array( 'setClass', 'nextClass', 'prevClass' );
	/** Repeats: every so many milliseconds, from half a second to a minute (5 seconds when not set). */
	const INTERVAL_MS     = 5000;
	const INTERVAL_MIN_MS = 500;
	const INTERVAL_MAX_MS = 60000;

	const STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	/** Set on the first block that has interactions, so the script loads once. */
	private static $front_ready = false;

	/* ------------------------------------------------------------------
	 * Catalogs
	 * ---------------------------------------------------------------- */

	/** The groups of the condition list, in order. */
	public static function groups() {
		return array(
			'post'  => __( 'Post', 'snn' ),
			'page'  => __( 'Page and archive', 'snn' ),
			'user'  => __( 'User', 'snn' ),
			'date'  => __( 'Date and time', 'snn' ),
			'visit' => __( 'Visitor and browser', 'snn' ),
			'other' => __( 'Other', 'snn' ),
		);
	}

	/**
	 * The conditions. key => group, label, compare (operator => label), value (the kind of the value field), and left when
	 * the condition has its own left side: true for dynamic data, or the label of a name field (a meta key, a URL parameter,
	 * a cookie, a taxonomy). placeholder: the hint of the value field. The checks are WordPress's own functions and the
	 * dynamic tags' data (dynamic-data.php), so a condition and a tag of the same name read the same value.
	 */
	public static function catalog() {
		$is   = array(
			'==' => __( 'is', 'snn' ),
			'!=' => __( 'is not', 'snn' ),
		);
		$text = $is + array(
			'contains'     => __( 'contains', 'snn' ),
			'contains_not' => __( 'does not contain', 'snn' ),
		);
		$full = $text + array(
			'empty'     => __( 'is empty', 'snn' ),
			'empty_not' => __( 'is not empty', 'snn' ),
		);
		$num  = $is + array(
			'<'  => __( 'less than', 'snn' ),
			'>'  => __( 'more than', 'snn' ),
			'<=' => __( 'at most', 'snn' ),
			'>=' => __( 'at least', 'snn' ),
		);
		$when = array(
			'<'  => __( 'before', 'snn' ),
			'>'  => __( 'after', 'snn' ),
			'==' => __( 'is', 'snn' ),
			'!=' => __( 'is not', 'snn' ),
		);
		$has  = array(
			'==' => __( 'has', 'snn' ),
			'!=' => __( 'has not', 'snn' ),
		);
		return array(
			// Post: the post being shown (in a query loop: the post of the loop).
			'post_id'        => array( 'group' => 'post', 'label' => __( 'Post ID', 'snn' ), 'compare' => $num, 'value' => 'text', 'placeholder' => '42' ),
			'post_title'     => array( 'group' => 'post', 'label' => __( 'Post title', 'snn' ), 'compare' => $full, 'value' => 'text' ),
			'post_slug'      => array( 'group' => 'post', 'label' => __( 'Post slug', 'snn' ), 'compare' => $text, 'value' => 'text', 'placeholder' => 'about-us' ),
			'post_type'      => array( 'group' => 'post', 'label' => __( 'Post type', 'snn' ), 'compare' => $is, 'value' => 'post_type' ),
			'post_status'    => array( 'group' => 'post', 'label' => __( 'Post status', 'snn' ), 'compare' => $is, 'value' => 'status' ),
			'post_parent'    => array( 'group' => 'post', 'label' => __( 'Post parent ID', 'snn' ), 'compare' => $is, 'value' => 'text', 'placeholder' => __( '0: no parent', 'snn' ) ),
			'post_author'    => array( 'group' => 'post', 'label' => __( 'Post author', 'snn' ), 'compare' => $is, 'value' => 'author' ),
			'post_date'      => array( 'group' => 'post', 'label' => __( 'Post date', 'snn' ), 'compare' => $when, 'value' => 'date' ),
			'post_modified'  => array( 'group' => 'post', 'label' => __( 'Post last changed', 'snn' ), 'compare' => $when, 'value' => 'date' ),
			'post_age_days'  => array( 'group' => 'post', 'label' => __( 'Post age in days', 'snn' ), 'compare' => $num, 'value' => 'number', 'placeholder' => '30' ),
			'featured_image' => array( 'group' => 'post', 'label' => __( 'Featured image', 'snn' ), 'compare' => $has, 'value' => 'none' ),
			'post_excerpt'   => array( 'group' => 'post', 'label' => __( 'Excerpt (written)', 'snn' ), 'compare' => $has, 'value' => 'none' ),
			'post_format'    => array( 'group' => 'post', 'label' => __( 'Post format', 'snn' ), 'compare' => $is, 'value' => 'post_format' ),
			'post_template'  => array( 'group' => 'post', 'label' => __( 'Page template', 'snn' ), 'compare' => $is, 'value' => 'text', 'placeholder' => __( 'empty: default', 'snn' ) ),
			'post_term'      => array( 'group' => 'post', 'label' => __( 'Post term', 'snn' ), 'compare' => $has, 'value' => 'text', 'left' => __( 'Taxonomy', 'snn' ), 'left_placeholder' => 'category', 'placeholder' => __( 'term slug or ID', 'snn' ) ),
			'post_comments'  => array( 'group' => 'post', 'label' => __( 'Comment count', 'snn' ), 'compare' => $num, 'value' => 'number', 'placeholder' => '0' ),
			'comments_open'  => array( 'group' => 'post', 'label' => __( 'Comments open', 'snn' ), 'compare' => array( '==' => __( 'is', 'snn' ) ), 'value' => 'yes' ),
			'sticky'         => array( 'group' => 'post', 'label' => __( 'Sticky post', 'snn' ), 'compare' => array( '==' => __( 'is', 'snn' ) ), 'value' => 'yes' ),
			'password'       => array( 'group' => 'post', 'label' => __( 'Password protected', 'snn' ), 'compare' => array( '==' => __( 'is', 'snn' ) ), 'value' => 'yes' ),
			'post_meta'      => array( 'group' => 'post', 'label' => __( 'Custom field', 'snn' ), 'compare' => $full + array( '<' => __( 'less than', 'snn' ), '>' => __( 'more than', 'snn' ) ), 'value' => 'text', 'left' => __( 'Field key', 'snn' ), 'left_placeholder' => 'price' ),
			// Page and archive: what kind of page is open (WordPress's conditional tags).
			'page_type'      => array( 'group' => 'page', 'label' => __( 'Page type', 'snn' ), 'compare' => $is, 'value' => 'page_type' ),
			'archive_type'   => array( 'group' => 'page', 'label' => __( 'Archive of post type', 'snn' ), 'compare' => $is, 'value' => 'post_type' ),
			'archive_term'   => array( 'group' => 'page', 'label' => __( 'Archive term', 'snn' ), 'compare' => $is, 'value' => 'text', 'left' => __( 'Taxonomy', 'snn' ), 'left_placeholder' => 'category', 'placeholder' => __( 'term slug or ID', 'snn' ) ),
			'search_term'    => array( 'group' => 'page', 'label' => __( 'Search words', 'snn' ), 'compare' => $full, 'value' => 'text' ),
			'paged'          => array( 'group' => 'page', 'label' => __( 'Page number (pagination)', 'snn' ), 'compare' => $num, 'value' => 'number', 'placeholder' => '1' ),
			'language'       => array( 'group' => 'page', 'label' => __( 'Language', 'snn' ), 'compare' => $text, 'value' => 'text', 'placeholder' => 'de_DE' ),
			// User: the visitor who is logged in.
			'user_logged_in' => array( 'group' => 'user', 'label' => __( 'User login', 'snn' ), 'compare' => array( '==' => __( 'is', 'snn' ) ), 'value' => 'login' ),
			'user_role'      => array( 'group' => 'user', 'label' => __( 'User role', 'snn' ), 'compare' => $is, 'value' => 'role' ),
			'user_id'        => array( 'group' => 'user', 'label' => __( 'User ID', 'snn' ), 'compare' => $num, 'value' => 'text', 'placeholder' => '1' ),
			'user_can'       => array( 'group' => 'user', 'label' => __( 'User can', 'snn' ), 'compare' => $is, 'value' => 'text', 'placeholder' => 'edit_posts' ),
			'user_is_author' => array( 'group' => 'user', 'label' => __( 'User wrote this post', 'snn' ), 'compare' => array( '==' => __( 'is', 'snn' ) ), 'value' => 'yes' ),
			'user_registered' => array( 'group' => 'user', 'label' => __( 'User registered', 'snn' ), 'compare' => $when, 'value' => 'date' ),
			'user_meta'      => array( 'group' => 'user', 'label' => __( 'User field', 'snn' ), 'compare' => $full + array( '<' => __( 'less than', 'snn' ), '>' => __( 'more than', 'snn' ) ), 'value' => 'text', 'left' => __( 'Field key', 'snn' ), 'left_placeholder' => 'plan' ),
			// Date and time: the site's time zone (Settings, General).
			'weekday'        => array( 'group' => 'date', 'label' => __( 'Weekday', 'snn' ), 'compare' => $is, 'value' => 'weekday' ),
			'date'           => array( 'group' => 'date', 'label' => __( 'Date (today)', 'snn' ), 'compare' => $when, 'value' => 'date' ),
			'time'           => array( 'group' => 'date', 'label' => __( 'Time of day', 'snn' ), 'compare' => $when, 'value' => 'time' ),
			'datetime'       => array( 'group' => 'date', 'label' => __( 'Date and time', 'snn' ), 'compare' => $when, 'value' => 'datetime' ),
			'month'          => array( 'group' => 'date', 'label' => __( 'Month', 'snn' ), 'compare' => $is, 'value' => 'month' ),
			'day_of_month'   => array( 'group' => 'date', 'label' => __( 'Day of the month', 'snn' ), 'compare' => $num, 'value' => 'number', 'placeholder' => '24' ),
			'year'           => array( 'group' => 'date', 'label' => __( 'Year', 'snn' ), 'compare' => $num, 'value' => 'number', 'placeholder' => '2027' ),
			// Visitor and browser: read from the request. A page cache keeps one version for every visitor, so these need a cache that varies, or none.
			'browser'        => array( 'group' => 'visit', 'label' => __( 'Browser', 'snn' ), 'compare' => $is, 'value' => 'browser' ),
			'os'             => array( 'group' => 'visit', 'label' => __( 'Operating system', 'snn' ), 'compare' => $is, 'value' => 'os' ),
			'device'         => array( 'group' => 'visit', 'label' => __( 'Device', 'snn' ), 'compare' => $is, 'value' => 'device' ),
			'url'            => array( 'group' => 'visit', 'label' => __( 'Page URL', 'snn' ), 'compare' => $text, 'value' => 'text', 'placeholder' => '/shop/' ),
			'url_parameter'  => array( 'group' => 'visit', 'label' => __( 'URL parameter', 'snn' ), 'compare' => $full, 'value' => 'text', 'left' => __( 'Parameter', 'snn' ), 'left_placeholder' => 'utm_source' ),
			'referrer'       => array( 'group' => 'visit', 'label' => __( 'Came from (referrer)', 'snn' ), 'compare' => $full, 'value' => 'text', 'placeholder' => 'google.' ),
			'cookie'         => array( 'group' => 'visit', 'label' => __( 'Cookie', 'snn' ), 'compare' => $full, 'value' => 'text', 'left' => __( 'Cookie name', 'snn' ), 'left_placeholder' => 'consent' ),
			// Other.
			'dynamic_data'   => array(
				'group'   => 'other',
				'label'   => __( 'Dynamic data', 'snn' ),
				'compare' => $full + array(
					'<' => __( 'less than', 'snn' ),
					'>' => __( 'more than', 'snn' ),
				),
				'value'   => 'text',
				'left'    => true,
			),
			'site_option'    => array( 'group' => 'other', 'label' => __( 'Site option', 'snn' ), 'compare' => $full, 'value' => 'text', 'left' => __( 'Option name', 'snn' ), 'left_placeholder' => 'blogname' ),
			'plugin_active'  => array( 'group' => 'other', 'label' => __( 'Plugin active', 'snn' ), 'compare' => $is, 'value' => 'text', 'placeholder' => 'woocommerce/woocommerce.php' ),
		);
	}

	/** The page types of the Page type condition, each a WordPress conditional tag (see is_page_type()). */
	public static function page_types() {
		$types = array(
			'front'      => __( 'Front page', 'snn' ),
			'blog'       => __( 'Blog (posts page)', 'snn' ),
			'singular'   => __( 'Any single post or page', 'snn' ),
			'single'     => __( 'Single post', 'snn' ),
			'page'       => __( 'Page', 'snn' ),
			'attachment' => __( 'Attachment', 'snn' ),
			'archive'    => __( 'Any archive', 'snn' ),
			'category'   => __( 'Category archive', 'snn' ),
			'tag'        => __( 'Tag archive', 'snn' ),
			'tax'        => __( 'Custom taxonomy archive', 'snn' ),
			'post_type_archive' => __( 'Post type archive', 'snn' ),
			'author'     => __( 'Author archive', 'snn' ),
			'date'       => __( 'Date archive', 'snn' ),
			'search'     => __( 'Search results', 'snn' ),
			'404'        => __( 'Not found (404)', 'snn' ),
			'paged'      => __( 'Page 2 or later of a list', 'snn' ),
		);
		if ( class_exists( 'WooCommerce' ) ) {
			$types += array(
				'shop'     => __( 'Shop', 'snn' ),
				'product'  => __( 'Product', 'snn' ),
				'product_category' => __( 'Product category', 'snn' ),
				'cart'     => __( 'Cart', 'snn' ),
				'checkout' => __( 'Checkout', 'snn' ),
				'account'  => __( 'My account', 'snn' ),
			);
		}
		return $types;
	}

	/** Whether the page open is of a page type. */
	private static function is_page_type( $type ) {
		switch ( $type ) {
			case 'front':
				return is_front_page();
			case 'blog':
				return is_home();
			case 'singular':
				return is_singular();
			case 'single':
				return is_single();
			case 'page':
				return is_page();
			case 'attachment':
				return is_attachment();
			case 'archive':
				return is_archive();
			case 'category':
				return is_category();
			case 'tag':
				return is_tag();
			case 'tax':
				return is_tax();
			case 'post_type_archive':
				return is_post_type_archive();
			case 'author':
				return is_author();
			case 'date':
				return is_date();
			case 'search':
				return is_search();
			case '404':
				return is_404();
			case 'paged':
				return is_paged();
			case 'shop':
				return function_exists( 'is_shop' ) && is_shop();
			case 'product':
				return function_exists( 'is_product' ) && is_product();
			case 'product_category':
				return function_exists( 'is_product_category' ) && is_product_category();
			case 'cart':
				return function_exists( 'is_cart' ) && is_cart();
			case 'checkout':
				return function_exists( 'is_checkout' ) && is_checkout();
			case 'account':
				return function_exists( 'is_account_page' ) && is_account_page();
		}
		return false;
	}

	/** The visitor's browser, operating system and device, read from the user agent. 'other' when unknown. */
	public static function client( $what, $ua = null ) {
		$ua = null === $ua ? ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '' ) : (string) $ua; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		switch ( $what ) {
			case 'browser':
				// The order matters: Edge, Opera and Samsung say Chrome too, and Chrome says Safari.
				foreach ( array( 'edge' => '/Edg(e|A|iOS)?\//', 'opera' => '/OPR\/|Opera/', 'samsung' => '/SamsungBrowser/', 'firefox' => '/Firefox\/|FxiOS/', 'chrome' => '/Chrome\/|CriOS/', 'safari' => '/Safari\//' ) as $name => $re ) {
					if ( preg_match( $re, $ua ) ) {
						return $name;
					}
				}
				return 'other';
			case 'os':
				foreach ( array( 'ios' => '/iPhone|iPad|iPod/', 'android' => '/Android/', 'windows' => '/Windows/', 'mac' => '/Macintosh|Mac OS X/', 'linux' => '/Linux|X11/' ) as $name => $re ) {
					if ( preg_match( $re, $ua ) ) {
						return $name;
					}
				}
				return 'other';
			case 'device':
				return preg_match( '/Mobi|Android|iPhone|iPad|iPod|Tablet/i', $ua ) ? 'mobile' : 'desktop';
		}
		return 'other';
	}

	/** The taxonomy term open in an archive, or of a post: by slug or ID. */
	private static function term_matches( $term, $want ) {
		return $term && ( (string) $term->term_id === $want || $term->slug === $want );
	}

	public static function trigger_labels() {
		return array(
			'click'            => __( 'Click', 'snn' ),
			'dblclick'         => __( 'Double click', 'snn' ),
			'mouseenter'       => __( 'Hover (mouse enters)', 'snn' ),
			'mouseleave'       => __( 'Mouse leaves', 'snn' ),
			'focus'            => __( 'Gets focus (inside too)', 'snn' ),
			'blur'             => __( 'Loses focus', 'snn' ),
			'enterView'        => __( 'Enters the viewport', 'snn' ),
			'leaveView'        => __( 'Leaves the viewport', 'snn' ),
			'scroll'           => __( 'Page scrolled to…', 'snn' ),
			'mouseleaveWindow' => __( 'Mouse leaves the window', 'snn' ),
			'formSubmit'       => __( 'Form is sent', 'snn' ),
			'formChange'       => __( 'Form field changes', 'snn' ),
			'formInput'        => __( 'Typing in a form field', 'snn' ),
			'pageLoad'         => __( 'Page loads', 'snn' ),
			'interval'         => __( 'Repeats every…', 'snn' ),
		);
	}

	public static function action_labels() {
		return array(
			'show'           => __( 'Show element', 'snn' ),
			'hide'           => __( 'Hide element', 'snn' ),
			'toggle'         => __( 'Show or hide (toggle)', 'snn' ),
			'toggleClass'    => __( 'Toggle class', 'snn' ),
			'addClass'       => __( 'Add class', 'snn' ),
			'removeClass'    => __( 'Remove class', 'snn' ),
			'setClass'       => __( 'Set one class from a group', 'snn' ),
			'nextClass'      => __( 'Next class in group', 'snn' ),
			'prevClass'      => __( 'Previous class in group', 'snn' ),
			'setAttribute'     => __( 'Set attribute', 'snn' ),
			'removeAttribute'  => __( 'Remove attribute', 'snn' ),
			'toggleAttribute'  => __( 'Toggle attribute', 'snn' ),
			'storageSet'       => __( 'Browser storage: save', 'snn' ),
			'storageRemove'    => __( 'Browser storage: remove', 'snn' ),
			'storageIncrement' => __( 'Browser storage: count up', 'snn' ),
			'focusElement'     => __( 'Move focus to element', 'snn' ),
			'scrollTo'       => __( 'Scroll to element', 'snn' ),
			'startAnimation' => __( 'Start animation', 'snn' ),
		);
	}

	/**
	 * The normal animations Start animation can play, as Bricks names them (value => label). Each value has its
	 * keyframes in assets/interactions.js; a value with no keyframes there does nothing. The values with "In" in
	 * the name start hidden on load, as Bricks does, and show when they run.
	 */
	public static function animation_types() {
		return array(
			'fadeIn'         => __( 'Fade In', 'snn' ),
			'fadeInUp'       => __( 'Fade In Up', 'snn' ),
			'fadeInDown'     => __( 'Fade In Down', 'snn' ),
			'fadeInLeft'     => __( 'Fade In Left', 'snn' ),
			'fadeInRight'    => __( 'Fade In Right', 'snn' ),
			'fadeOut'        => __( 'Fade Out', 'snn' ),
			'fadeOutUp'      => __( 'Fade Out Up', 'snn' ),
			'fadeOutDown'    => __( 'Fade Out Down', 'snn' ),
			'fadeOutLeft'    => __( 'Fade Out Left', 'snn' ),
			'fadeOutRight'   => __( 'Fade Out Right', 'snn' ),
			'slideInUp'      => __( 'Slide In Up', 'snn' ),
			'slideInDown'    => __( 'Slide In Down', 'snn' ),
			'slideInLeft'    => __( 'Slide In Left', 'snn' ),
			'slideInRight'   => __( 'Slide In Right', 'snn' ),
			'slideOutUp'     => __( 'Slide Out Up', 'snn' ),
			'slideOutDown'   => __( 'Slide Out Down', 'snn' ),
			'slideOutLeft'   => __( 'Slide Out Left', 'snn' ),
			'slideOutRight'  => __( 'Slide Out Right', 'snn' ),
			'zoomIn'         => __( 'Zoom In', 'snn' ),
			'zoomOut'        => __( 'Zoom Out', 'snn' ),
			'rotateIn'       => __( 'Rotate In', 'snn' ),
			'rotateOut'      => __( 'Rotate Out', 'snn' ),
			'flipInX'        => __( 'Flip In X', 'snn' ),
			'flipInY'        => __( 'Flip In Y', 'snn' ),
			'flipOutX'       => __( 'Flip Out X', 'snn' ),
			'flipOutY'       => __( 'Flip Out Y', 'snn' ),
			'bounce'         => __( 'Bounce', 'snn' ),
			'pulse'          => __( 'Pulse', 'snn' ),
			'flash'          => __( 'Flash', 'snn' ),
			'shakeX'         => __( 'Shake X', 'snn' ),
			'shakeY'         => __( 'Shake Y', 'snn' ),
			'swing'          => __( 'Swing', 'snn' ),
			'wobble'         => __( 'Wobble', 'snn' ),
			'heartBeat'      => __( 'Heart Beat', 'snn' ),
		);
	}

	/** The choices of a select value field, by its kind. Empty for the free-text and date kinds. */
	private static function options( $kind ) {
		switch ( $kind ) {
			case 'login':
				return self::pairs(
					array(
						'1' => __( 'Logged in', 'snn' ),
						'0' => __( 'Logged out', 'snn' ),
					)
				);
			case 'status':
				return self::pairs(
					array(
						'publish' => __( 'Published', 'snn' ),
						'draft'   => __( 'Draft', 'snn' ),
						'pending' => __( 'Pending', 'snn' ),
						'private' => __( 'Private', 'snn' ),
					)
				);
			case 'weekday':
				return self::pairs(
					array(
						'1' => __( 'Monday', 'snn' ),
						'2' => __( 'Tuesday', 'snn' ),
						'3' => __( 'Wednesday', 'snn' ),
						'4' => __( 'Thursday', 'snn' ),
						'5' => __( 'Friday', 'snn' ),
						'6' => __( 'Saturday', 'snn' ),
						'7' => __( 'Sunday', 'snn' ),
					)
				);
			case 'role':
				return self::pairs( wp_roles()->get_names() );
			case 'post_type':
				return SNN_Query_Loop::post_type_options();
			case 'yes':
				return self::pairs( array( '1' => __( 'Yes', 'snn' ), '0' => __( 'No', 'snn' ) ) );
			case 'page_type':
				return self::pairs( self::page_types() );
			case 'post_format':
				$formats = array( 'standard' => __( 'Standard', 'snn' ) );
				foreach ( get_post_format_strings() as $slug => $label ) {
					$formats[ $slug ] = $label;
				}
				return self::pairs( $formats );
			case 'author':
				$authors = array();
				foreach ( get_users( array( 'capability' => array( 'edit_posts' ), 'number' => 200, 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) {
					$authors[ (string) $u->ID ] = $u->display_name;
				}
				return self::pairs( $authors );
			case 'month':
				$months = array();
				for ( $m = 1; $m <= 12; $m++ ) {
					$months[ (string) $m ] = date_i18n( 'F', mktime( 0, 0, 0, $m, 1, 2026 ) );
				}
				return self::pairs( $months );
			case 'browser':
				return self::pairs( array( 'chrome' => 'Chrome', 'firefox' => 'Firefox', 'safari' => 'Safari', 'edge' => 'Edge', 'opera' => 'Opera', 'samsung' => 'Samsung Internet', 'other' => __( 'Other', 'snn' ) ) );
			case 'os':
				return self::pairs( array( 'windows' => 'Windows', 'mac' => 'macOS', 'ios' => 'iOS / iPadOS', 'android' => 'Android', 'linux' => 'Linux', 'other' => __( 'Other', 'snn' ) ) );
			case 'device':
				return self::pairs( array( 'mobile' => __( 'Phone or tablet', 'snn' ), 'desktop' => __( 'Computer', 'snn' ) ) );
		}
		return array();
	}

	private static function pairs( array $map ) {
		$out = array();
		foreach ( $map as $value => $label ) {
			$out[] = array(
				'value' => (string) $value,
				'label' => $label,
			);
		}
		return $out;
	}

	/** Everything the editor needs: the catalogs and their choices. Passed to block-tools.js. */
	public static function editor_data() {
		$conditions = array();
		foreach ( self::catalog() as $key => $def ) {
			$conditions[] = array(
				'key'     => $key,
				'group'   => $def['group'],
				'label'   => $def['label'],
				'value'   => $def['value'],
				'left'    => ! empty( $def['left'] ),
				'leftLabel' => is_string( $def['left'] ?? null ) ? $def['left'] : '',
				'leftPlaceholder' => (string) ( $def['left_placeholder'] ?? '' ),
				'placeholder' => (string) ( $def['placeholder'] ?? '' ),
				'compare' => self::pairs( $def['compare'] ),
				'options' => self::options( $def['value'] ),
			);
		}
		return array(
			'groups'         => self::groups(),
			'conditions'     => $conditions,
			'triggers'       => self::pairs( self::trigger_labels() ),
			'actions'        => self::pairs( self::action_labels() ),
			'classActions'   => self::CLASS_ACTIONS,
			'attrActions'    => self::ATTR_ACTIONS,
			'storageActions' => self::STORAGE_ACTIONS,
			'storageChecks'  => self::pairs( array(
				'exists'  => __( 'exists', 'snn' ),
				'missing' => __( 'does not exist', 'snn' ),
				'=='      => __( 'is', 'snn' ),
				'!='      => __( 'is not', 'snn' ),
				'<'       => __( 'less than', 'snn' ),
				'>'       => __( 'more than', 'snn' ),
			) ),
			'groupActions'   => self::GROUP_ACTIONS,
			'intervalMs'     => array( 'default' => self::INTERVAL_MS, 'min' => self::INTERVAL_MIN_MS, 'max' => self::INTERVAL_MAX_MS ),
			'animationTypes' => self::pairs( self::animation_types() ),
			'animationMs'    => array( 'default' => self::ANIMATION_MS, 'max' => self::ANIMATION_MAX_MS ),
			// The GSAP Animations icon shows only while the GSAP setting is on.
			'gsap'           => SNN_Animation::enabled(),
		);
	}

	/* ------------------------------------------------------------------
	 * Sanitizing (the saved values, checked against the catalogs)
	 * ---------------------------------------------------------------- */

	/** Sets of conditions: a list of lists. Unknown keys and operators are dropped or replaced by the first choice. */
	public static function sanitize_conditions( $value ) {
		$sets = array();
		if ( ! is_array( $value ) ) {
			return $sets;
		}
		foreach ( array_slice( $value, 0, self::MAX_SETS ) as $set ) {
			if ( ! is_array( $set ) ) {
				continue;
			}
			$clean = array();
			foreach ( array_slice( $set, 0, self::MAX_CONDITIONS ) as $condition ) {
				$one = self::sanitize_condition( $condition );
				if ( null !== $one ) {
					$clean[] = $one;
				}
			}
			if ( $clean ) {
				$sets[] = $clean;
			}
		}
		return $sets;
	}

	private static function sanitize_condition( $c ) {
		if ( ! is_array( $c ) ) {
			return null;
		}
		$catalog = self::catalog();
		$key     = isset( $c['key'] ) && is_string( $c['key'] ) ? $c['key'] : '';
		if ( ! isset( $catalog[ $key ] ) ) {
			return null;
		}
		$def = $catalog[ $key ];

		$compare = isset( $c['compare'] ) && is_string( $c['compare'] ) ? $c['compare'] : '';
		if ( ! array_key_exists( $compare, $def['compare'] ) ) {
			$compare = (string) array_key_first( $def['compare'] );
		}

		$raw   = isset( $c['value'] ) && is_scalar( $c['value'] ) ? (string) $c['value'] : '';
		$value = self::value_for( $def['value'], $raw );

		$out = array(
			'key'     => $key,
			'compare' => $compare,
			'value'   => $value,
		);
		if ( ! empty( $def['left'] ) ) {
			$left           = isset( $c['dynamic'] ) && is_scalar( $c['dynamic'] ) ? (string) $c['dynamic'] : '';
			// A name (meta key, parameter, cookie, taxonomy, option) keeps the characters names use; dynamic data keeps its tags.
			$out['dynamic'] = true === $def['left'] ? mb_substr( sanitize_text_field( $left ), 0, 300 ) : mb_substr( preg_replace( '/[^A-Za-z0-9_.:\-\[\]]/', '', $left ), 0, 100 );
		}
		return $out;
	}

	/** One value, checked against its kind. Text may hold dynamic tags. */
	private static function value_for( $kind, $raw ) {
		switch ( $kind ) {
			case 'login':
				return in_array( $raw, array( '0', '1' ), true ) ? $raw : '1';
			case 'status':
				return in_array( $raw, self::STATUSES, true ) ? $raw : 'publish';
			case 'weekday':
				return in_array( $raw, array( '1', '2', '3', '4', '5', '6', '7' ), true ) ? $raw : '1';
			case 'role':
			case 'post_type':
				return sanitize_key( $raw );
			case 'date':
				return ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) && checkdate( (int) substr( $raw, 5, 2 ), (int) substr( $raw, 8, 2 ), (int) substr( $raw, 0, 4 ) ) ) ? $raw : '';
			case 'time':
				return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $raw ) ? $raw : '';
			case 'datetime':
				$raw = str_replace( ' ', 'T', $raw );
				return preg_match( '/^(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d$/', $raw, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $raw : '';
			case 'number':
				$raw = str_replace( ',', '.', trim( $raw ) );
				return is_numeric( $raw ) || false !== strpos( $raw, '{' ) ? mb_substr( sanitize_text_field( $raw ), 0, 300 ) : '';
			case 'none':
				return '';
			case 'yes':
				return '0' === $raw ? '0' : '1';
			case 'month':
				return in_array( $raw, array_map( 'strval', range( 1, 12 ) ), true ) ? $raw : '1';
			case 'page_type':
				return array_key_exists( $raw, self::page_types() ) ? $raw : 'front';
			case 'author':
				return (string) absint( $raw );
			case 'post_format':
			case 'browser':
			case 'os':
			case 'device':
				return sanitize_key( $raw );
		}
		return mb_substr( sanitize_text_field( $raw ), 0, 300 );
	}

	/**
	 * Interactions: trigger, action, target and, for class actions, the class names. The target is self, a CSS ID, or a
	 * class written with its dot (.tab-btn: every element with that class). A group action (set one, next, previous) keeps
	 * one class of its group on the target; Set one names it in pick. Repeats has its time in every (ms).
	 */
	public static function sanitize_interactions( $value ) {
		$out = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( array_slice( $value, 0, self::MAX_INTERACTIONS ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$trigger = isset( $item['trigger'] ) && is_string( $item['trigger'] ) ? $item['trigger'] : '';
			$action  = isset( $item['action'] ) && is_string( $item['action'] ) ? $item['action'] : '';
			if ( ! in_array( $trigger, self::TRIGGERS, true ) || ! in_array( $action, self::ACTIONS, true ) ) {
				continue;
			}

			$raw_target = isset( $item['target'] ) && is_scalar( $item['target'] ) ? trim( (string) $item['target'] ) : 'self';
			// A class target keeps its dot; an ID or self keeps only the ID characters.
			$target = '.' === substr( $raw_target, 0, 1 ) ? '.' . sanitize_html_class( substr( $raw_target, 1 ) ) : preg_replace( '/[^A-Za-z0-9_-]/', '', $raw_target );
			if ( '.' === $target ) {
				continue;
			}
			if ( 'self' !== $target && '' === $target ) {
				continue; // An element picked by ID but no ID given: nothing to act on.
			}

			$names = '';
			if ( in_array( $action, self::CLASS_ACTIONS, true ) ) {
				$names = self::class_names( isset( $item['value'] ) && is_scalar( $item['value'] ) ? (string) $item['value'] : '' );
				if ( '' === $names ) {
					continue;
				}
			}

			// Start animation: one of the normal animations (animation_types), with its duration and delay.
			if ( 'startAnimation' === $action ) {
				$type = isset( $item['value'] ) && is_string( $item['value'] ) ? $item['value'] : '';
				if ( ! array_key_exists( $type, self::animation_types() ) ) {
					continue;
				}
				$names = $type;
			}

			$row = array(
				'trigger' => $trigger,
				'action'  => $action,
				'target'  => '' === $target ? 'self' : $target,
				'value'   => $names,
			);
			if ( in_array( $action, self::GROUP_ACTIONS, true ) ) {
				$group = explode( ' ', $names );
				$pick  = sanitize_html_class( isset( $item['pick'] ) && is_scalar( $item['pick'] ) ? (string) $item['pick'] : '' );
				if ( 'setClass' === $action ) {
					if ( '' === $pick || ! in_array( $pick, $group, true ) ) {
						continue; // Set one needs a class of its group.
					}
					$row['pick'] = $pick;
				}
			}
			if ( 'toggleClass' === $action && 'click' === $trigger && in_array( $item['state'] ?? '', self::TOGGLE_STATES, true ) ) {
				$row['state'] = $item['state'];
			}
			if ( 'interval' === $trigger ) {
				$every        = isset( $item['every'] ) && is_numeric( $item['every'] ) ? (int) round( (float) $item['every'] ) : self::INTERVAL_MS;
				$row['every'] = min( self::INTERVAL_MAX_MS, max( self::INTERVAL_MIN_MS, $every ) );
			}
			if ( 'startAnimation' === $action ) {
				$row['duration'] = self::milliseconds( $item['duration'] ?? null, self::ANIMATION_MS );
				$row['delay']    = self::milliseconds( $item['delay'] ?? null, 0 );
			}
			if ( in_array( $action, self::ATTR_ACTIONS, true ) ) {
				$attr = self::attribute_name( $item['attr'] ?? '' );
				if ( '' === $attr ) {
					continue;
				}
				$row['attr'] = $attr;
				if ( 'setAttribute' === $action ) {
					$val = self::attribute_value( $attr, $item['value'] ?? '' );
					if ( null === $val ) {
						continue;
					}
					$row['value'] = $val;
				}
			}
			if ( in_array( $action, self::STORAGE_ACTIONS, true ) ) {
				$key = self::storage_key( $item['key'] ?? '' );
				if ( '' === $key ) {
					continue;
				}
				$row['store'] = 'session' === ( $item['store'] ?? '' ) ? 'session' : 'local';
				$row['key']   = $key;
				if ( 'storageSet' === $action ) {
					$row['value'] = is_scalar( $item['value'] ?? null ) ? mb_substr( sanitize_text_field( (string) $item['value'] ), 0, 300 ) : '';
				}
			}
			if ( 'scroll' === $trigger ) {
				$at          = strtolower( trim( is_scalar( $item['offset'] ?? null ) ? (string) $item['offset'] : '' ) );
				$row['offset'] = preg_match( self::SCROLL_RE, $at ) ? $at : '300px';
				$row['dir']    = 'up' === ( $item['dir'] ?? '' ) ? 'up' : 'down';
			}
			if ( in_array( $trigger, array( 'scroll', 'enterView', 'leaveView', 'mouseleaveWindow' ), true ) && ! empty( $item['repeat'] ) && 'mouseleaveWindow' !== $trigger ) {
				$row['repeat'] = true; // Every time, not only the first.
			}
			$if = self::storage_check( $item['if'] ?? null );
			if ( $if ) {
				$row['if'] = $if;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * An attribute name the Set, Remove and Toggle attribute actions may change: letters, digits, - _ : . and starting with a
	 * letter. Event handlers (on…) and style are refused: those would run code or bypass the style controls. '' when refused.
	 */
	public static function attribute_name( $raw ) {
		$name = strtolower( trim( is_scalar( $raw ) ? (string) $raw : '' ) );
		if ( ! preg_match( '/^[a-z][a-z0-9_:.-]{0,59}$/', $name ) || 0 === strpos( $name, 'on' ) || in_array( $name, array( 'style', 'srcdoc', 'formaction', 'xlink:href' ), true ) ) {
			return '';
		}
		return $name;
	}

	/** An attribute value: plain text. A link attribute only takes a safe URL (no javascript:). null when refused. */
	public static function attribute_value( $name, $raw ) {
		$value = mb_substr( sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' ), 0, 300 );
		if ( in_array( $name, array( 'href', 'src', 'action', 'poster', 'data' ), true ) && '' !== $value ) {
			$url = esc_url_raw( $value );
			return '' === $url ? null : $url;
		}
		return $value;
	}

	/** A browser storage key: letters, digits and - _ . (up to 60). The front end stores it as snn: + key. */
	public static function storage_key( $raw ) {
		$key = trim( is_scalar( $raw ) ? (string) $raw : '' );
		return preg_match( '/^[A-Za-z0-9_.-]{1,60}$/', $key ) ? $key : '';
	}

	/** "Only if": a check of browser storage that must hold for the interaction to run. null when not set or broken. */
	public static function storage_check( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$key = self::storage_key( $raw['key'] ?? '' );
		$is  = is_string( $raw['compare'] ?? null ) && in_array( $raw['compare'], self::STORAGE_CHECKS, true ) ? $raw['compare'] : 'exists';
		if ( '' === $key ) {
			return null;
		}
		$out = array(
			'store'   => 'session' === ( $raw['store'] ?? '' ) ? 'session' : 'local',
			'key'     => $key,
			'compare' => $is,
		);
		if ( ! in_array( $is, array( 'exists', 'missing' ), true ) ) {
			$out['value'] = is_scalar( $raw['value'] ?? null ) ? mb_substr( sanitize_text_field( (string) $raw['value'] ), 0, 300 ) : '';
		}
		return $out;
	}

	/** A time in milliseconds, from 0 to the longest allowed. Anything that is not a number gives the default. */
	private static function milliseconds( $raw, $default ) {
		if ( ! is_numeric( $raw ) ) {
			return $default;
		}
		return min( self::ANIMATION_MAX_MS, max( 0, (int) round( (float) $raw ) ) );
	}

	/** Class names separated by spaces, each cleaned as a CSS class. */
	private static function class_names( $raw ) {
		$names = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', trim( $raw ) ) ) );
		return implode( ' ', array_unique( $names ) );
	}

	/* ------------------------------------------------------------------
	 * Conditions: evaluated when the page is rendered
	 * ---------------------------------------------------------------- */

	/**
	 * True when the block should show. $dyn is the dynamic data context (post_id, index, count); with no
	 * post in it, the current post is used. No sets means the block always shows.
	 */
	public static function passes( array $sets, array $dyn = array() ) {
		if ( empty( $sets ) ) {
			return true;
		}
		$post_id = (int) ( $dyn['post_id'] ?? 0 );
		if ( ! $post_id ) {
			$post_id = (int) get_the_ID();
		}
		foreach ( $sets as $set ) {
			$all = true;
			foreach ( $set as $condition ) {
				if ( ! self::holds( $condition, $post_id, $dyn ) ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				return true;
			}
		}
		return false;
	}

	private static function holds( array $c, $post_id, array $dyn ) {
		$op    = $c['compare'];
		$right = trim( SNN_Dynamic_Data::render( (string) $c['value'], $dyn, 'plain' ) );
		$left  = (string) ( $c['dynamic'] ?? '' );
		$post  = $post_id ? get_post( $post_id ) : null;
		$user  = wp_get_current_user();

		switch ( $c['key'] ) {
			case 'post_id':
				return self::compare( (string) $post_id, $op, $right );
			case 'post_title':
				return self::compare( (string) get_the_title( $post_id ), $op, $right );
			case 'post_slug':
				return self::compare( $post ? $post->post_name : '', $op, $right );
			case 'post_type':
				return self::compare( (string) get_post_type( $post_id ), $op, $right );
			case 'post_status':
				return self::compare( (string) get_post_status( $post_id ), $op, $right );
			case 'post_parent':
				return self::compare( (string) ( $post ? $post->post_parent : 0 ), $op, '' === $right ? '0' : $right );
			case 'post_author':
				return self::compare( (string) ( $post ? $post->post_author : 0 ), $op, $right );
			case 'post_date':
				return self::compare( $post ? get_the_date( 'Y-m-d', $post ) : '', $op, $right );
			case 'post_modified':
				return self::compare( $post ? get_the_modified_date( 'Y-m-d', $post ) : '', $op, $right );
			case 'post_age_days':
				$age = $post ? floor( ( time() - (int) get_post_time( 'U', true, $post ) ) / DAY_IN_SECONDS ) : '';
				return self::compare( (string) $age, $op, $right );
			case 'featured_image':
				return self::yes( $post_id && has_post_thumbnail( $post_id ), $op );
			case 'post_excerpt':
				return self::yes( $post && '' !== trim( $post->post_excerpt ), $op );
			case 'post_format':
				return self::compare( $post ? ( get_post_format( $post ) ?: 'standard' ) : '', $op, $right );
			case 'post_template':
				return self::compare( $post ? (string) get_page_template_slug( $post ) : '', $op, $right );
			case 'post_term':
				$tax = '' === $left ? 'category' : $left;
				$has = $post && taxonomy_exists( $tax ) && has_term( is_numeric( $right ) ? (int) $right : $right, $tax, $post );
				return self::yes( $has, $op );
			case 'post_comments':
				return self::compare( (string) ( $post ? get_comments_number( $post ) : 0 ), $op, $right );
			case 'comments_open':
				return ( $post && comments_open( $post ) ) === ( '1' === $right );
			case 'sticky':
				return ( $post && is_sticky( $post->ID ) ) === ( '1' === $right );
			case 'password':
				return ( $post && post_password_required( $post ) ) === ( '1' === $right );
			case 'post_meta':
				if ( '' === $left || ! $post ) {
					return false;
				}
				return self::compare( self::text( get_post_meta( $post->ID, $left, true ) ), $op, $right );

			case 'page_type':
				$is = self::is_page_type( $right );
				return '!=' === $op ? ! $is : $is;
			case 'archive_type':
				$type = '';
				if ( is_post_type_archive() ) {
					$type = get_query_var( 'post_type' );
				} elseif ( is_home() || is_category() || is_tag() || is_date() || is_author() ) {
					$type = 'post';
				} elseif ( is_tax() && get_queried_object() instanceof WP_Term ) {
					$tax  = get_taxonomy( get_queried_object()->taxonomy );
					$type = $tax ? ( $tax->object_type[0] ?? '' ) : '';
				}
				return self::compare( is_array( $type ) ? (string) reset( $type ) : (string) $type, $op, $right );
			case 'archive_term':
				$term = get_queried_object();
				$ok   = $term instanceof WP_Term && ( '' === $left || $term->taxonomy === $left ) && self::term_matches( $term, $right );
				return '!=' === $op ? ! $ok : $ok;
			case 'search_term':
				return self::compare( (string) get_search_query( false ), $op, $right );
			case 'paged':
				return self::compare( (string) max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) ), $op, $right );
			case 'language':
				return self::compare( (string) determine_locale(), $op, $right );

			case 'user_logged_in':
				return self::compare( is_user_logged_in() ? '1' : '0', $op, $right );
			case 'user_role':
				$has = in_array( $right, (array) $user->roles, true );
				return '!=' === $op ? ! $has : $has;
			case 'user_id':
				return self::compare( (string) get_current_user_id(), $op, $right );
			case 'user_can':
				$can = '' !== $right && is_user_logged_in() && current_user_can( sanitize_key( $right ) );
				return '!=' === $op ? ! $can : $can;
			case 'user_is_author':
				$mine = is_user_logged_in() && $post && (int) $post->post_author === get_current_user_id();
				return $mine === ( '1' === $right );
			case 'user_registered':
				return self::compare( is_user_logged_in() ? gmdate( 'Y-m-d', strtotime( $user->user_registered ) ) : '', $op, $right ) && is_user_logged_in();
			case 'user_meta':
				if ( '' === $left || ! is_user_logged_in() || in_array( $left, array( 'session_tokens', 'user_pass' ), true ) ) {
					return 'empty' === $op || '!=' === $op || 'contains_not' === $op;
				}
				return self::compare( self::text( get_user_meta( get_current_user_id(), $left, true ) ), $op, $right );

			case 'weekday':
				return self::compare( (string) current_time( 'N' ), $op, $right );
			case 'date':
				return self::compare( (string) current_time( 'Y-m-d' ), $op, $right );
			case 'time':
				return self::compare( (string) current_time( 'H:i' ), $op, $right );
			case 'datetime':
				return self::compare( (string) current_time( 'Y-m-d\TH:i' ), $op, $right );
			case 'month':
				return self::compare( (string) current_time( 'n' ), $op, $right );
			case 'day_of_month':
				return self::compare( (string) current_time( 'j' ), $op, $right );
			case 'year':
				return self::compare( (string) current_time( 'Y' ), $op, $right );

			case 'browser':
			case 'os':
			case 'device':
				return self::compare( self::client( $c['key'] ), $op, $right );
			case 'url':
				$scheme = is_ssl() ? 'https://' : 'http://';
				$here   = $scheme . ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
				// "is" compares the path (or the whole address when one is typed), "contains" any part.
				$path = (string) wp_parse_url( $here, PHP_URL_PATH );
				return in_array( $op, array( '==', '!=' ), true ) && 0 !== strpos( $right, 'http' ) ? self::compare( untrailingslashit( $path ), $op, untrailingslashit( $right ) ) : self::compare( $here, $op, $right );
			case 'url_parameter':
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$value = '' !== $left && isset( $_GET[ $left ] ) && is_scalar( $_GET[ $left ] ) ? sanitize_text_field( wp_unslash( $_GET[ $left ] ) ) : '';
				return self::compare( $value, $op, $right );
			case 'referrer':
				return self::compare( (string) wp_get_raw_referer(), $op, $right );
			case 'cookie':
				$value = '' !== $left && isset( $_COOKIE[ $left ] ) && is_scalar( $_COOKIE[ $left ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $left ] ) ) : '';
				return self::compare( $value, $op, $right );

			case 'dynamic_data':
				$value = trim( SNN_Dynamic_Data::render( $left, $dyn, 'plain' ) );
				return self::compare( $value, $op, $right );
			case 'site_option':
				$value = in_array( $left, SNN_Dynamic_Data::allowed_options(), true ) ? self::text( get_option( $left ) ) : '';
				return self::compare( $value, $op, $right );
			case 'plugin_active':
				if ( ! function_exists( 'is_plugin_active' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				$on = '' !== $right && is_plugin_active( $right );
				return '!=' === $op ? ! $on : $on;
		}
		return false;
	}

	/** has / has not (and is: yes) of a yes or no check. */
	private static function yes( $true, $op ) {
		return '!=' === $op ? ! $true : (bool) $true;
	}

	/** A stored value as text: numbers and strings; a list reads as its values joined by commas. */
	private static function text( $value ) {
		if ( is_array( $value ) ) {
			return implode( ',', array_filter( $value, 'is_scalar' ) );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	private static function compare( $left, $op, $right ) {
		$left  = (string) $left;
		$right = (string) $right;
		switch ( $op ) {
			case '==':
				return self::equal( $left, $right );
			case '!=':
				return ! self::equal( $left, $right );
			case 'contains':
				return self::contains( $left, $right );
			case 'contains_not':
				return ! self::contains( $left, $right );
			case 'empty':
				return '' === $left;
			case 'empty_not':
				return '' !== $left;
			case '<':
				return self::order( $left, $right ) < 0;
			case '>':
				return self::order( $left, $right ) > 0;
			case '<=':
				return self::order( $left, $right ) <= 0;
			case '>=':
				return self::order( $left, $right ) >= 0;
		}
		return false;
	}

	private static function equal( $a, $b ) {
		return is_numeric( $a ) && is_numeric( $b ) ? (float) $a === (float) $b : $a === $b;
	}

	private static function contains( $haystack, $needle ) {
		return '' === $needle || false !== strpos( $haystack, $needle );
	}

	private static function order( $a, $b ) {
		return is_numeric( $a ) && is_numeric( $b ) ? ( (float) $a <=> (float) $b ) : strcmp( $a, $b );
	}

	/* ------------------------------------------------------------------
	 * Interactions: the front end
	 * ---------------------------------------------------------------- */

	/** The value of data-snn-interactions for a block, or '' when it has none. */
	public static function interactions_attribute( array $items ) {
		if ( empty( $items ) ) {
			return '';
		}
		$json = wp_json_encode( $items );
		return false === $json ? '' : $json;
	}

	/** Loads the interactions script in the footer, once per page. */
	public static function enqueue_front() {
		if ( self::$front_ready ) {
			return;
		}
		self::$front_ready = true;
		$js                = 'includes/block/front/interactions.js';
		wp_enqueue_script( 'snn-interactions', SNN_URL . $js, array(), self::version( $js ), true );
	}

	/**
	 * The version of a theme file for its script or style tag: its modified time, so a changed file is loaded again.
	 * The block files share this one (layout blocks, Image block, global styles).
	 */
	public static function version( $file ) {
		return file_exists( SNN_PATH . $file ) ? (string) filemtime( SNN_PATH . $file ) : '1';
	}
}

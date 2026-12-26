<?php
/**
 * Dynamic data: tags such as {the_title} that a field fills in when the page is shown.
 *
 * The names follow Bricks, so they are familiar: {post_title}, {author_name}, {site_title},
 * {cf_price} (a custom field), {wp_user_email} (the logged-in user). An argument comes after a
 * colon: {post_excerpt:20}, {post_date:F j, Y}. Modifiers come before the closing brace:
 *   {post_excerpt:20 @fallback:'No excerpt yet'}
 *   {format_date:2026-01-31 @from:Y-m-d @to:d/m/Y}
 *   {query_loop_index @start_at:1 @pad:2}
 * A tag that is not known stays as typed, so a mistake shows in the editor.
 *
 * Built from WordPress core only. Plugin tags (ACF, WooCommerce and so on) are not here yet.
 * Bricks's "output a PHP function" and do_action tags are left out on purpose: they run code.
 *
 * WordPress is trusted (owner, 26 Dec 2026): what a WordPress function prints, its tag prints as it is. WordPress checks
 * titles, content, excerpts, comments and descriptions when they are saved. Do not filter them here again. Checked here is
 * only what WordPress hands out raw for the theme to check: meta values and the address of the page ({url_parameter}).
 *
 * html(): the text of a block with its tags filled in. Modes of render(), for everything that is not page text:
 *   plain  text with no HTML (attributes, query fields, the editor preview)
 *   html   HTML is kept where a tag produces it (post content, links), everything else escaped
 *   url    the result passed through esc_url_raw()
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Dynamic_Data {

	const REST_NS = 'snn/v1';

	/** Nested dynamic posts stop here, so a post cannot show itself forever. */
	const MAX_DEPTH = 5;

	/** {name}, {name:argument} and modifiers before the closing brace. */
	const PATTERN = '/\{([a-z][a-z0-9_]*)(?::([^{}]*?))?((?:\s+@[a-z_-]+(?::(?:\'[^\']*\'|[^\s{}]*))?)*)\s*\}/';

	/**
	 * Core names. Each WordPress template tag a theme developer knows from single.php works as a tag of the
	 * same name: {the_title}, {the_date:F j, Y}, {the_terms:genre @sep:' / '}. Modifiers take core's own
	 * argument names (@before, @after, @sep, @in_same_term, @prev_text, @mid_size). New tags follow the same
	 * rule: name a tag after the core function that returns the value.
	 *
	 * core name => array( tag, fixed argument or null, modifiers added when missing ).
	 */
	public static function aliases() {
		return array(
			// Post
			'the_title'                  => array( 'post_title' ),
			'the_title_link'             => array( 'post_title', 'link' ),
			'the_id'                     => array( 'post_id' ),
			'the_permalink'              => array( 'post_url' ),
			'get_permalink'              => array( 'post_url' ),
			'the_date'                   => array( 'post_date' ),
			'get_the_date'               => array( 'post_date' ),
			'the_time'                   => array( 'post_time' ),
			'the_modified_date'          => array( 'post_modified' ),
			'the_content'                => array( 'post_content' ),
			'the_excerpt'                => array( 'post_excerpt' ),
			'get_post_type'              => array( 'post_type' ),
			'comments_number'            => array( 'post_comments_count' ),
			'get_comments_number'        => array( 'post_comments_count' ),
			'get_comments_link'          => array( 'post_comments_url' ),
			'wp_list_comments'           => array( 'post_comments' ),
			'get_edit_post_link'         => array( 'post_edit_url' ),
			'get_post_format'            => array( 'post_format' ),
			'the_category'               => array( 'post_terms', 'category', array( 'link' => '', 'category_list' => '' ) ),
			'the_tags'                   => array( 'post_terms', 'post_tag', array( 'link' => '' ) ),
			'the_terms'                  => array( 'post_terms', null, array( 'link' => '' ) ),
			'get_the_term_list'          => array( 'post_terms', null, array( 'link' => '' ) ),
			'the_post_thumbnail'         => array( 'featured_image_tag' ),
			'the_post_thumbnail_url'     => array( 'featured_image' ),
			'get_the_post_thumbnail_url' => array( 'featured_image' ),
			'the_post_thumbnail_caption' => array( 'featured_image_caption' ),
			'previous_post_link'         => array( 'previous_post' ),
			'next_post_link'             => array( 'next_post' ),
			'get_post_meta'              => array( 'post_meta' ),
			// Author
			'the_author'                 => array( 'author_name' ),
			'the_author_posts_link'      => array( 'author_name', 'link' ),
			'get_author_posts_url'       => array( 'author_archive_url' ),
			'the_author_meta'            => array( 'author_meta' ),
			'get_the_author_meta'        => array( 'author_meta' ),
			'get_avatar_url'             => array( 'author_avatar' ),
			'count_user_posts'           => array( 'author_posts_count' ),
			// Site
			'home_url'                   => array( 'site_url' ),
			'wp_login_url'               => array( 'site_login' ),
			'wp_logout_url'              => array( 'site_logout' ),
			'get_privacy_policy_url'     => array( 'privacy_policy_url' ),
			'get_stylesheet_directory_uri' => array( 'theme_url' ),
			'get_option'                 => array( 'site_option' ),
			// Archive and terms
			'the_archive_title'          => array( 'archive_title' ),
			'the_archive_description'    => array( 'archive_description' ),
			'single_term_title'          => array( 'term_name' ),
			'single_cat_title'           => array( 'term_name' ),
			'single_tag_title'           => array( 'term_name' ),
			'term_description'           => array( 'term_description' ),
			'get_term_link'              => array( 'term_url' ),
			'get_term_meta'              => array( 'term_meta' ),
			'paginate_links'             => array( 'pagination' ),
			'the_search_query'           => array( 'search_term' ),
			'get_search_query'           => array( 'search_term' ),
			// Date
			'wp_date'                    => array( 'current_wp_date' ),
			// Logged-in user
			'get_current_user_id'        => array( 'wp_user_id' ),
		);
	}

	/** Older modifier names, kept working: old => core argument name. */
	const MODIFIER_ALIASES = array(
		'same_term' => 'in_same_term',
		'prev'      => 'prev_text',
		'next'      => 'next_text',
	);

	private static $depth = 0;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/** The groups of the picker, in order. */
	public static function groups() {
		return array(
			'post'    => __( 'Post', 'snn' ),
			'author'  => __( 'Author', 'snn' ),
			'site'    => __( 'Site', 'snn' ),
			'archive' => __( 'Archive', 'snn' ),
			'terms'   => __( 'Terms', 'snn' ),
			'date'    => __( 'Date', 'snn' ),
			'query'   => __( 'Query loop', 'snn' ),
			'user'    => __( 'Logged-in user', 'snn' ),
			'custom'  => __( 'Custom fields', 'snn' ),
			'misc'    => __( 'Misc', 'snn' ),
		);
	}

	/**
	 * The tags: key => array( group, label, hint ). The hint says what goes after the colon.
	 * cf_ is a prefix: {cf_price} reads the custom field "price" of the current post.
	 */
	public static function tags() {
		return array(
			// Post
			'post_title'          => array( 'post', __( 'The title', 'snn' ), __( 'add :link to make it a link', 'snn' ) ),
			'post_id'             => array( 'post', __( 'The ID', 'snn' ) ),
			'post_url'            => array( 'post', __( 'The permalink', 'snn' ) ),
			'post_slug'           => array( 'post', __( 'Post slug', 'snn' ) ),
			'post_type'           => array( 'post', __( 'Post type', 'snn' ) ),
			'post_date'           => array( 'post', __( 'The date', 'snn' ), __( 'PHP date format, for example F j, Y', 'snn' ) ),
			'post_modified'       => array( 'post', __( 'The modified date', 'snn' ), __( 'PHP date format', 'snn' ) ),
			'post_time'           => array( 'post', __( 'The time', 'snn' ), __( 'PHP time format, for example H:i', 'snn' ) ),
			'post_comments_count' => array( 'post', __( 'Post comments count', 'snn' ) ),
			'post_comments'       => array( 'post', __( 'Post comments', 'snn' ) ),
			'post_content'        => array( 'post', __( 'The content', 'snn' ) ),
			'post_excerpt'        => array( 'post', __( 'The excerpt', 'snn' ), __( 'number of words', 'snn' ) ),
			'read_more'           => array( 'post', __( 'Read more link', 'snn' ) ),
			'featured_image'      => array( 'post', __( 'The post thumbnail URL', 'snn' ), __( 'image size, for example large', 'snn' ) ),
			'featured_image_tag'  => array( 'post', __( 'The post thumbnail', 'snn' ), __( 'image size, for example large', 'snn' ) ),
			'featured_image_alt'  => array( 'post', __( 'Featured image alt text', 'snn' ) ),
			'featured_image_caption' => array( 'post', __( 'The post thumbnail caption', 'snn' ) ),
			'post_terms'          => array( 'post', __( 'The terms', 'snn' ), __( 'taxonomy, for example category or post_tag; @sep and @link', 'snn' ) ),
			'previous_post'       => array( 'post', __( 'Previous post link', 'snn' ), __( 'add :title or :url for text only; @in_same_term, @taxonomy, @excluded_terms', 'snn' ) ),
			'next_post'           => array( 'post', __( 'Next post link', 'snn' ), __( 'add :title or :url for text only; @in_same_term, @taxonomy, @excluded_terms', 'snn' ) ),
			'post_parent_title'   => array( 'post', __( 'Parent page title', 'snn' ), __( 'add :link to make it a link', 'snn' ) ),
			'post_parent_url'     => array( 'post', __( 'Parent page link', 'snn' ) ),
			'post_edit_url'       => array( 'post', __( 'Edit link (editors only)', 'snn' ) ),
			'post_comments_url'   => array( 'post', __( 'Comments link', 'snn' ) ),
			'post_format'         => array( 'post', __( 'Post format', 'snn' ) ),
			// Author
			'author_id'           => array( 'author', __( 'Author ID', 'snn' ) ),
			'author_name'         => array( 'author', __( 'The author', 'snn' ) ),
			'author_bio'          => array( 'author', __( 'Author bio', 'snn' ) ),
			'author_email'        => array( 'author', __( 'Author email', 'snn' ) ),
			'author_website'      => array( 'author', __( 'Author website', 'snn' ) ),
			'author_archive_url'  => array( 'author', __( 'Author archive URL', 'snn' ) ),
			'author_avatar'       => array( 'author', __( 'Author avatar URL', 'snn' ), __( 'image size in pixels', 'snn' ) ),
			'author_meta'         => array( 'author', __( 'Author meta', 'snn' ), __( 'add the meta key after a colon', 'snn' ) ),
			'author_posts_count'  => array( 'author', __( 'Author posts count', 'snn' ) ),
			// Site
			'site_title'          => array( 'site', __( 'Site title', 'snn' ) ),
			'site_tagline'        => array( 'site', __( 'Site tagline', 'snn' ) ),
			'site_url'            => array( 'site', __( 'Site URL', 'snn' ) ),
			'site_login'          => array( 'site', __( 'Login URL', 'snn' ) ),
			'site_logout'         => array( 'site', __( 'Logout URL', 'snn' ) ),
			'url_parameter'       => array( 'site', __( 'URL parameter', 'snn' ), __( 'add the parameter name after a colon', 'snn' ) ),
			'bloginfo'            => array( 'site', __( 'Site info', 'snn' ), __( 'a key of bloginfo(), for example name, language or rss2_url', 'snn' ) ),
			'privacy_policy_url'  => array( 'site', __( 'Privacy policy URL', 'snn' ) ),
			'theme_url'           => array( 'site', __( 'Theme folder URL', 'snn' ) ),
			'site_option'         => array( 'site', __( 'Site setting', 'snn' ), __( 'option name, for example date_format', 'snn' ) ),
			// Archive
			'archive_title'       => array( 'archive', __( 'The archive title', 'snn' ) ),
			'archive_description' => array( 'archive', __( 'The archive description', 'snn' ) ),
			'breadcrumbs'         => array( 'archive', __( 'Breadcrumbs', 'snn' ) ),
			'pagination'          => array( 'archive', __( 'Pagination', 'snn' ), __( '@prev_text, @next_text, @mid_size, @end_size, @show_all', 'snn' ) ),
			'current_page'        => array( 'archive', __( 'Current page number', 'snn' ) ),
			'total_pages'         => array( 'archive', __( 'Total pages', 'snn' ) ),
			'results_count'       => array( 'archive', __( 'Results count (archive or search)', 'snn' ) ),
			// Terms (the term of the archive, or the term of a query loop item)
			'term_id'             => array( 'terms', __( 'Term ID', 'snn' ) ),
			'term_name'           => array( 'terms', __( 'Term name', 'snn' ) ),
			'term_taxonomy_slug'  => array( 'terms', __( 'Term taxonomy slug', 'snn' ) ),
			'term_slug'           => array( 'terms', __( 'Term slug', 'snn' ) ),
			'term_count'          => array( 'terms', __( 'Term count', 'snn' ) ),
			'term_url'            => array( 'terms', __( 'Term archive URL', 'snn' ) ),
			'term_parent'         => array( 'terms', __( 'Term parent', 'snn' ) ),
			'term_children'       => array( 'terms', __( 'Term children', 'snn' ) ),
			'term_description'    => array( 'terms', __( 'Term description', 'snn' ) ),
			'term_meta'           => array( 'terms', __( 'Term meta', 'snn' ), __( 'add the meta key after a colon', 'snn' ) ),
			// Date
			'current_date'        => array( 'date', __( 'Current date (UTC)', 'snn' ), __( 'PHP date format', 'snn' ) ),
			'current_wp_date'     => array( 'date', __( 'Current date (site time zone)', 'snn' ), __( 'PHP date format', 'snn' ) ),
			'format_date'         => array( 'date', __( 'Format a date', 'snn' ), __( 'type the date after the colon; @from and @to set the formats', 'snn' ) ),
			// Query loop
			'query_loop_index'    => array( 'query', __( 'Query loop index', 'snn' ), __( 'modifiers @start_at and @pad', 'snn' ) ),
			'query_results_count' => array( 'query', __( 'Query results count', 'snn' ) ),
			// Logged-in user
			'wp_user_id'              => array( 'user', __( 'User ID', 'snn' ) ),
			'wp_user_login'           => array( 'user', __( 'Username', 'snn' ) ),
			'wp_user_email'           => array( 'user', __( 'Email', 'snn' ) ),
			'wp_user_url'             => array( 'user', __( 'Website', 'snn' ) ),
			'wp_user_role'            => array( 'user', __( 'Role', 'snn' ) ),
			'wp_user_registered_date' => array( 'user', __( 'Registered date', 'snn' ), __( 'PHP date format', 'snn' ) ),
			'wp_user_nicename'        => array( 'user', __( 'Nicename', 'snn' ) ),
			'wp_user_nickname'        => array( 'user', __( 'Nickname', 'snn' ) ),
			'wp_user_description'     => array( 'user', __( 'Bio', 'snn' ) ),
			'wp_user_first_name'      => array( 'user', __( 'First name', 'snn' ) ),
			'wp_user_last_name'       => array( 'user', __( 'Last name', 'snn' ) ),
			'wp_user_display_name'    => array( 'user', __( 'Display name', 'snn' ) ),
			'wp_user_picture'         => array( 'user', __( 'Profile picture URL', 'snn' ), __( 'image size in pixels', 'snn' ) ),
			'wp_user_meta'            => array( 'user', __( 'User meta', 'snn' ), __( 'add the meta key after a colon', 'snn' ) ),
			// Custom fields
			'cf_'                 => array( 'custom', __( 'Custom field of this post', 'snn' ), __( 'type the field name after cf_, for example cf_price', 'snn' ) ),
			'option'              => array( 'custom', __( 'Field of an options page', 'snn' ), __( 'add the field name after a colon', 'snn' ) ),
			'row'                 => array( 'query', __( 'Field of the row a loop shows', 'snn' ), __( 'add the field name after a colon; for pictures url, alt or caption', 'snn' ) ),
			'post_meta'           => array( 'custom', __( 'Post meta', 'snn' ), __( 'add the meta key after a colon', 'snn' ) ),
			// Misc
			'search_term'         => array( 'misc', __( 'Search term', 'snn' ) ),
			'cookie_list'         => array( 'misc', __( 'Services of the cookie banner', 'snn' ), __( 'for the privacy policy: purpose, provider, storage time', 'snn' ) ),
			'suggested_page'      => array( 'misc', __( 'Page probably meant (404)', 'snn' ), __( 'add :link to make it a link, :url for its address', 'snn' ) ),
		);
	}

	/** The picker's data for the block editor. */
	public static function for_editor() {
		// The picker inserts the core name ({the_title}) when a tag has one; the snn name still works.
		$core = array();
		foreach ( self::aliases() as $name => $alias ) {
			if ( ! isset( $core[ $alias[0] ] ) && ! isset( $alias[1] ) ) {
				$core[ $alias[0] ] = $name;
			}
		}
		$tags = array();
		foreach ( self::tags() as $key => $tag ) {
			$tags[] = array(
				'key'   => $core[ $key ] ?? $key,
				'name'  => $key,
				'group' => $tag[0],
				'label' => $tag[1],
				'hint'  => $tag[2] ?? '',
			);
		}
		// The site's own fields come first, by their labels.
		$own = class_exists( 'SNN_Fields' ) ? SNN_Fields::for_editor() : array( 'groups' => array(), 'tags' => array(), 'loops' => array() );
		return array(
			'groups' => $own['groups'] + self::groups(),
			'tags'   => array_merge( $own['tags'], $tags ),
			'loops'  => $own['loops'],
		);
	}

	/**
	 * Replace every tag in a string.
	 *
	 * @param string $input Text with tags, for example "By {author_name}".
	 * @param array  $ctx   post_id, term, index, count. Empty values come from the current page.
	 * @param string $mode  plain, html or url (see the top of this file).
	 */
	public static function render( $input, array $ctx = array(), $mode = 'plain' ) {
		$input = (string) $input;
		if ( false === strpos( $input, '{' ) ) {
			return 'url' === $mode ? esc_url_raw( $input ) : $input;
		}
		$ctx = self::context( $ctx );
		$input = preg_replace( '/\{(site_url|home_url)\}\/+/', '{$1}', $input ); // The address ends with a slash already: {site_url}/about/.
		return preg_replace_callback(
			self::PATTERN,
			function ( $m ) use ( $ctx, $mode ) {
				return self::replace( $m, $ctx, $mode );
			},
			$input
		);
	}

	/**
	 * A text of a block for the page. What was typed keeps the formats of wp_kses_post(). What a WordPress function gave
	 * is put in afterwards, untouched. A tag inside an HTML attribute (href="{the_permalink}") is always plain text.
	 */
	public static function html( $input, array $ctx = array() ) {
		$input = (string) $input;
		if ( false === strpos( $input, '{' ) ) {
			return wp_kses_post( $input );
		}
		static $salt = '';
		$salt  = '' !== $salt ? $salt : 'snntag' . wp_generate_password( 16, false );
		$ctx   = self::context( $ctx );
		$input = preg_replace( '/\{(site_url|home_url)\}\/+/', '{$1}', $input );
		$input = preg_replace_callback(
			'/<[a-z][^<>]*\{[^<>]*>/i',
			function ( $element ) use ( $ctx ) {
				return preg_replace_callback( self::PATTERN, function ( $m ) use ( $ctx ) {
					return esc_attr( self::replace( $m, $ctx, 'plain' ) );
				}, $element[0] );
			},
			$input
		);
		$values = array();
		$input  = preg_replace_callback(
			self::PATTERN,
			function ( $m ) use ( $ctx, $salt, &$values ) {
				$values[] = self::replace( $m, $ctx, 'html' );
				return $salt . 'x' . ( count( $values ) - 1 ) . 'x';
			},
			$input
		);
		$out   = wp_kses_post( $input );
		$token = '/' . $salt . 'x(\d+)x/';
		// Broken HTML around a tag must not turn its value into a part of an element.
		$out = preg_replace_callback(
			'/<[^<>]*' . $salt . '[^<>]*>/',
			function ( $element ) use ( $token, $values ) {
				return preg_replace_callback( $token, fn( $m ) => esc_attr( wp_strip_all_tags( $values[ (int) $m[1] ] ) ), $element[0] );
			},
			$out
		);
		return preg_replace_callback( $token, fn( $m ) => $values[ (int) $m[1] ], $out );
	}

	/**
	 * Run a callback with a post as the global post, so the WordPress functions and filters
	 * (the_content and so on) read that post. Restores the previous one afterwards.
	 */
	public static function with_post( $post, callable $callback ) {
		if ( self::$depth >= self::MAX_DEPTH ) {
			return '';
		}
		$previous = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post;
		setup_postdata( $post );
		self::$depth++;
		try {
			$result = $callback();
		} finally {
			self::$depth--;
			$GLOBALS['post'] = $previous;
			if ( $previous instanceof WP_Post ) {
				setup_postdata( $previous );
			}
		}
		return $result;
	}

	/** Fill in the post, term and loop data a tag may need, from the current page when missing. */
	public static function context( array $ctx = array() ) {
		$ctx = wp_parse_args(
			$ctx,
			array(
				'post_id' => 0,
				'term'    => null,
				'index'   => null,
				'count'   => null,
			)
		);
		if ( empty( $ctx['post_id'] ) ) {
			$ctx['post_id'] = (int) get_the_ID();
		}
		if ( empty( $ctx['term'] ) ) {
			$object         = get_queried_object();
			$ctx['term']    = $object instanceof WP_Term ? $object : null;
		}
		return $ctx;
	}

	/* ------------------------------------------------------------------
	 * Parsing and output
	 * ---------------------------------------------------------------- */

	private static function replace( array $m, array $ctx, $mode ) {
		$tag  = $m[1];
		$arg  = isset( $m[2] ) ? trim( $m[2] ) : '';
		$mods = self::modifiers( $m[3] ?? '' );

		// A core name ({the_title}) reads the tag it stands for.
		$aliases = self::aliases();
		if ( isset( $aliases[ $tag ] ) ) {
			$alias = $aliases[ $tag ];
			$tag   = $alias[0];
			if ( isset( $alias[1] ) && null !== $alias[1] ) {
				$arg = '' !== $arg && 'post_terms' !== $tag ? $arg : $alias[1];
			}
			$mods = $mods + ( $alias[2] ?? array() );
		}

		$value = self::value( $tag, $arg, $mods, $ctx );
		if ( null === $value ) {
			return $m[0]; // Unknown tag: left as typed.
		}
		list( $text, $is_html ) = $value;

		if ( isset( $mods['fallback'] ) && self::is_empty( $text ) ) {
			$text    = $mods['fallback'];
			$is_html = false;
		}
		if ( ! $is_html ) {
			// Plain text is stored escaped (&amp;, &hellip;); decode it once, so each output escapes it once.
			$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		}

		switch ( $mode ) {
			case 'html':
				$out = $is_html ? $text : esc_html( $text );
				break;
			case 'url':
				return esc_url_raw( wp_strip_all_tags( $text ) );
			default:
				$out = wp_strip_all_tags( $text );
				$out = $is_html ? html_entity_decode( $out, ENT_QUOTES, 'UTF-8' ) : $out;
		}

		// @before and @after, like the_title( $before, $after ): added only when there is a value.
		if ( ! self::is_empty( $out ) ) {
			$before = $mods['before'] ?? '';
			$after  = $mods['after'] ?? '';
			if ( 'html' === $mode ) {
				$before = esc_html( $before );
				$after  = esc_html( $after );
			}
			$out = $before . $out . $after;
		}
		return $out;
	}

	/** Nothing to read and nothing to see: a picture, a video or a form is not empty. */
	private static function is_empty( $html ) {
		return '' === trim( wp_strip_all_tags( $html ) ) && ! preg_match( '/<(img|picture|svg|iframe|video|audio|canvas|object|embed|form|input|script|style)\b/i', $html );
	}

	/** @fallback:'text' @from:Y-m-d and so on, as key => value. */
	private static function modifiers( $string ) {
		$out = array();
		if ( preg_match_all( '/@([a-z_-]+)(?::(?:\'([^\']*)\'|([^\s{}]*)))?/', (string) $string, $all, PREG_SET_ORDER ) ) {
			foreach ( $all as $mod ) {
				// Core argument names use underscores; @start-at and @start_at are the same.
				$mod[1] = str_replace( '-', '_', $mod[1] );
				$mod[1] = self::MODIFIER_ALIASES[ $mod[1] ] ?? $mod[1];
				$value = '';
				if ( isset( $mod[2] ) && '' !== $mod[2] ) {
					$value = $mod[2];
				} elseif ( isset( $mod[3] ) ) {
					$value = $mod[3];
				}
				$out[ $mod[1] ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The value of one tag: array( text, is_html ), or null when the tag is not known.
	 */
	private static function value( $tag, $arg, array $mods, array $ctx ) {
		$post = $ctx['post_id'] ? get_post( $ctx['post_id'] ) : null;
		$term = $ctx['term'];

		// Custom field: cf_ and the field name.
		if ( 0 === strpos( $tag, 'cf_' ) ) {
			if ( strlen( $tag ) === 3 ) {
				return null;
			}
			$key = substr( $tag, 3 );
			$own = self::field( 'post', $key . ( '' !== $arg ? ':' . $arg : '' ), $post ? $post->ID : 0, $post ? $post->post_type : '' );
			if ( $own ) {
				return $own;
			}
			return self::raw( $post && self::meta_allowed( $key, 'post' ) ? get_post_meta( $post->ID, $key, true ) : '' );
		}

		switch ( $tag ) {
			// Post
			case 'post_title':
				if ( ! $post ) {
					return self::t( '' );
				}
				$title = get_the_title( $post );
				return self::h( 'link' === $arg ? '<a href="' . esc_url( get_permalink( $post ) ) . '">' . $title . '</a>' : $title );
			case 'post_id':
				return self::t( $post ? (string) $post->ID : '' );
			case 'post_url':
				return self::t( $post ? get_permalink( $post ) : '' );
			case 'post_slug':
				return self::t( $post ? $post->post_name : '' );
			case 'post_type':
				if ( ! $post ) {
					return self::t( '' );
				}
				$type = get_post_type_object( $post->post_type );
				return self::t( $type ? $type->labels->singular_name : $post->post_type );
			case 'post_date':
				if ( $post && isset( $mods['relative'] ) ) {
					return self::t( self::relative( get_post_timestamp( $post ) ) );
				}
				return self::t( $post ? get_the_date( $arg, $post ) : '' );
			case 'post_modified':
				if ( $post && isset( $mods['relative'] ) ) {
					return self::t( self::relative( get_post_timestamp( $post, 'modified' ) ) );
				}
				return self::t( $post ? get_the_modified_date( $arg, $post ) : '' );
			case 'post_time':
				return self::t( $post ? get_the_time( $arg, $post ) : '' );
			case 'post_comments_count':
				return self::t( $post ? (string) get_comments_number( $post ) : '' );
			case 'post_comments':
				if ( ! $post ) {
					return self::h( '' );
				}
				$comments = get_comments(
					array(
						'post_id' => $post->ID,
						'status'  => 'approve',
					)
				);
				return self::h( (string) wp_list_comments( array( 'echo' => false ), $comments ) );
			case 'post_content':
				if ( ! $post ) {
					return self::h( '' );
				}
				// As the_content() and the Content block do it: the password form, "more" and the pages of a post included.
				return self::h( (string) self::with_post( $post, function () {
					$content = get_the_content();
					if ( has_block( 'core/nextpage' ) ) {
						$content .= wp_link_pages( array( 'echo' => 0 ) );
					}
					return str_replace( ']]>', ']]&gt;', apply_filters( 'the_content', $content ) );
				} ) );
			case 'post_excerpt':
				if ( ! $post ) {
					return self::t( '' );
				}
				// A password-protected post: core's own text (get_the_excerpt() says there is no excerpt), never its content.
				if ( '' !== $arg && ctype_digit( $arg ) && ! post_password_required( $post ) ) {
					$own = '' === $post->post_excerpt ? SNN_Excerpt::of( $post, (int) $arg ) : '';
					if ( '' !== $own ) {
						return self::t( $own );
					}
					$source = '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content;
					if ( class_exists( 'SNN_TR_Front' ) && '' !== SNN_TR_Front::lang() ) {
						$source = SNN_TR_Front::source( $post );
					}
					return self::t( wp_trim_words( wp_strip_all_tags( $source ), (int) $arg ) );
				}
				return self::h( get_the_excerpt( $post ) );
			case 'read_more':
				if ( ! $post ) {
					return self::h( '' );
				}
				return self::h( '<a class="more-link" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'Read more', 'snn' ) . '</a>' );
			case 'featured_image':
				if ( ! $post ) {
					return self::t( '' );
				}
				$url = get_the_post_thumbnail_url( $post, '' !== $arg ? $arg : 'full' );
				return self::t( $url ? $url : '' );
			case 'featured_image_tag':
				return self::h( $post ? get_the_post_thumbnail( $post, '' !== $arg ? $arg : 'large' ) : '' );
			case 'featured_image_alt':
				$thumb = $post ? get_post_thumbnail_id( $post ) : 0;
				return self::t( $thumb ? self::scalar( get_post_meta( $thumb, '_wp_attachment_image_alt', true ) ) : '' );
			case 'featured_image_caption':
				$thumb = $post ? get_post_thumbnail_id( $post ) : 0;
				return self::h( $thumb ? (string) wp_get_attachment_caption( $thumb ) : '' );
			case 'post_terms':
				if ( ! $post ) {
					return self::t( '' );
				}
				$taxonomy = '' !== $arg ? $arg : 'category';
				$terms    = taxonomy_exists( $taxonomy ) ? get_the_terms( $post, $taxonomy ) : false;
				if ( ! is_array( $terms ) ) {
					return self::t( '' );
				}
				$sep = isset( $mods['sep'] ) ? $mods['sep'] : ', ';
				if ( isset( $mods['link'] ) ) {
					$list = isset( $mods['category_list'] ) ? get_the_category_list( esc_html( $sep ), '', $post->ID ) : get_the_term_list( $post->ID, $taxonomy, '', esc_html( $sep ) );
					return self::h( is_string( $list ) ? $list : '' );
				}
				return self::t( implode( $sep, wp_list_pluck( $terms, 'name' ) ) );
			case 'previous_post':
			case 'next_post':
				if ( ! $post ) {
					return self::t( '' );
				}
				// Arguments of previous_post_link(): @in_same_term, @excluded_terms (IDs, comma separated), @taxonomy.
				$adjacent = self::with_post( $post, function () use ( $tag, $mods ) {
					$taxonomy = ! empty( $mods['taxonomy'] ) && taxonomy_exists( $mods['taxonomy'] ) ? $mods['taxonomy'] : 'category';
					$excluded = isset( $mods['excluded_terms'] ) ? array_filter( array_map( 'absint', explode( ',', $mods['excluded_terms'] ) ) ) : '';
					return get_adjacent_post( isset( $mods['in_same_term'] ), $excluded, 'previous_post' === $tag, $taxonomy );
				} );
				if ( ! $adjacent instanceof WP_Post ) {
					return self::t( '' );
				}
				if ( 'title' === $arg ) {
					return self::h( get_the_title( $adjacent ) );
				}
				if ( 'url' === $arg ) {
					return self::t( get_permalink( $adjacent ) );
				}
				$rel = 'previous_post' === $tag ? 'prev' : 'next';
				return self::h( '<a href="' . esc_url( get_permalink( $adjacent ) ) . '" rel="' . $rel . '">' . get_the_title( $adjacent ) . '</a>' );
			case 'post_parent_title':
			case 'post_parent_url':
				$parent = $post && $post->post_parent ? get_post( $post->post_parent ) : null;
				if ( ! $parent ) {
					return self::t( '' );
				}
				if ( 'post_parent_url' === $tag ) {
					return self::t( get_permalink( $parent ) );
				}
				if ( 'link' === $arg ) {
					return self::h( '<a href="' . esc_url( get_permalink( $parent ) ) . '">' . get_the_title( $parent ) . '</a>' );
				}
				return self::h( get_the_title( $parent ) );
			case 'post_edit_url':
				// Only for people who may edit the post; empty for visitors, like edit_post_link().
				return self::t( $post && current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post->ID, 'raw' ) : '' );
			case 'post_comments_url':
				return self::t( $post ? get_comments_link( $post ) : '' );
			case 'post_format':
				if ( ! $post ) {
					return self::t( '' );
				}
				$format = get_post_format( $post );
				return self::t( $format ? get_post_format_string( $format ) : '' );

			// Author (the post's author, or the author of an author archive)
			case 'author_id':
			case 'author_name':
			case 'author_bio':
			case 'author_email':
			case 'author_website':
			case 'author_archive_url':
			case 'author_avatar':
			case 'author_meta':
				$map = array(
					'author_id'          => 'id',
					'author_name'        => 'display_name',
					'author_bio'         => 'description',
					'author_email'       => 'email',
					'author_website'     => 'url',
					'author_archive_url' => 'archive_url',
					'author_avatar'      => 'avatar',
					'author_meta'        => 'meta',
				);
				$author = self::author_user( $post );
				$own    = 'author_meta' === $tag && $author ? self::field( 'user', $arg, $author->ID ) : null;
				if ( $own ) {
					return $own;
				}
				if ( 'author_name' === $tag && 'link' === $arg && $author ) {
					return self::h( '<a href="' . esc_url( get_author_posts_url( $author->ID, $author->user_nicename ) ) . '" rel="author">' . esc_html( $author->display_name ) . '</a>' );
				}
				return self::user_tag( $author, $map[ $tag ], $arg );
			case 'author_posts_count':
				$author = self::author_user( $post );
				return self::t( $author ? (string) count_user_posts( $author->ID, $post ? $post->post_type : 'post', true ) : '' );

			// Site
			case 'site_title':
				return self::t( get_bloginfo( 'name', 'display' ) );
			case 'site_tagline':
				return self::t( get_bloginfo( 'description', 'display' ) );
			case 'site_url':
				return self::t( home_url( '/' ) );
			case 'site_login':
				return self::t( wp_login_url() );
			case 'site_logout':
				return self::t( wp_logout_url() );
			case 'url_parameter':
				if ( '' === $arg ) {
					return self::t( '' );
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, shown as text.
				return self::t( isset( $_GET[ $arg ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $arg ] ) ) : '' );

			case 'bloginfo':
				return self::t( '' !== $arg && 'admin_email' !== $arg ? get_bloginfo( $arg, 'display' ) : '' );
			case 'post_meta':
				// {get_post_meta:price}, the core spelling of {cf_price}.
				$own = $post ? self::field( 'post', $arg, $post->ID, $post->post_type ) : null;
				return $own ? $own : self::raw( $post && '' !== $arg && self::meta_allowed( $arg, 'post' ) ? get_post_meta( $post->ID, $arg, true ) : '' );
			case 'privacy_policy_url':
				return self::t( get_privacy_policy_url() );
			case 'theme_url':
				return self::t( get_stylesheet_directory_uri() );
			case 'option':
			case 'get_options_fields': // The name in SNN-BRX.
				// Only fields of options pages, never another setting of WordPress.
				return self::field( 'option', $arg ) ?? self::t( '' );
			case 'row':
				return class_exists( 'SNN_Fields' ) ? SNN_Fields::row_tag( $arg ) : self::t( '' );
			case 'site_option':
				return self::t( in_array( $arg, self::allowed_options(), true ) ? self::scalar( get_option( $arg ) ) : '' );

			case 'breadcrumbs':
				return self::h( class_exists( 'SNN_SEO_Breadcrumbs' ) ? SNN_SEO_Breadcrumbs::html() : '' );

			// Archive (the main query of the page)
			case 'pagination':
				global $wp_query;
				// Arguments of paginate_links(): @prev_text, @next_text, @mid_size, @end_size, @show_all, @prev_next.
				$links = paginate_links(
					array(
						'total'     => (int) $wp_query->max_num_pages,
						'current'   => max( 1, (int) get_query_var( 'paged' ) ),
						'prev_text' => isset( $mods['prev_text'] ) ? esc_html( $mods['prev_text'] ) : __( '&laquo; Previous', 'snn' ),
						'next_text' => isset( $mods['next_text'] ) ? esc_html( $mods['next_text'] ) : __( 'Next &raquo;', 'snn' ),
						'mid_size'  => isset( $mods['mid_size'] ) ? absint( $mods['mid_size'] ) : 2,
						'end_size'  => isset( $mods['end_size'] ) ? absint( $mods['end_size'] ) : 1,
						'show_all'  => isset( $mods['show_all'] ) && 'false' !== $mods['show_all'],
						'prev_next' => ! isset( $mods['prev_next'] ) || 'false' !== $mods['prev_next'],
					)
				);
				return self::h( $links ? '<nav class="snn-pagination" aria-label="' . esc_attr__( 'Pagination', 'snn' ) . '">' . $links . '</nav>' : '' );
			case 'current_page':
				return self::t( (string) max( 1, (int) get_query_var( 'paged' ) ) );
			case 'total_pages':
				global $wp_query;
				return self::t( (string) max( 1, (int) $wp_query->max_num_pages ) );
			case 'results_count':
				global $wp_query;
				return self::t( (string) (int) $wp_query->found_posts );

			// Archive
			case 'archive_title':
				return self::h( get_the_archive_title() );
			case 'archive_description':
				return self::h( get_the_archive_description() );

			// Terms
			case 'term_id':
				return self::t( $term ? (string) $term->term_id : '' );
			case 'term_name':
				if ( $term && 'link' === $arg ) {
					$link = get_term_link( $term );
					if ( is_string( $link ) ) {
						return self::h( '<a href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a>' );
					}
				}
				return self::t( $term ? $term->name : '' );
			case 'term_taxonomy_slug':
				return self::t( $term ? $term->taxonomy : '' );
			case 'term_slug':
				return self::t( $term ? $term->slug : '' );
			case 'term_count':
				return self::t( $term ? (string) $term->count : '' );
			case 'term_url':
				$link = $term ? get_term_link( $term ) : '';
				return self::t( is_string( $link ) ? $link : '' );
			case 'term_parent':
				$parent = $term && $term->parent ? get_term( $term->parent, $term->taxonomy ) : null;
				return self::t( $parent instanceof WP_Term ? $parent->name : '' );
			case 'term_children':
				if ( ! $term ) {
					return self::t( '' );
				}
				$names = get_terms(
					array(
						'taxonomy'   => $term->taxonomy,
						'parent'     => $term->term_id,
						'hide_empty' => false,
						'fields'     => 'names',
					)
				);
				return self::t( is_array( $names ) ? implode( ', ', $names ) : '' );
			case 'term_description':
				return self::h( $term ? term_description( $term ) : '' );
			case 'term_meta':
				$own = $term ? self::field( 'term', $arg, $term->term_id, $term->taxonomy ) : null;
				return $own ? $own : self::raw( $term && '' !== $arg && self::meta_allowed( $arg, 'term' ) ? get_term_meta( $term->term_id, $arg, true ) : '' );

			// Date
			case 'current_date':
				return self::t( gmdate( '' !== $arg ? $arg : 'Y-m-d' ) );
			case 'current_wp_date':
				return self::t( wp_date( '' !== $arg ? $arg : get_option( 'date_format' ) ) );
			case 'format_date':
				return self::t( self::format_date( $arg, $mods ) );

			// Query loop
			case 'query_loop_index':
				if ( null === $ctx['index'] ) {
					return self::t( '' );
				}
				$number = (int) $ctx['index'] + (int) ( $mods['start_at'] ?? 0 );
				return self::t( str_pad( (string) $number, (int) ( $mods['pad'] ?? 0 ), '0', STR_PAD_LEFT ) );
			case 'query_results_count':
				return self::t( null === $ctx['count'] ? '' : (string) $ctx['count'] );

			// Logged-in user
			case 'wp_user_id':
			case 'wp_user_login':
			case 'wp_user_email':
			case 'wp_user_url':
			case 'wp_user_role':
			case 'wp_user_registered_date':
			case 'wp_user_nicename':
			case 'wp_user_nickname':
			case 'wp_user_description':
			case 'wp_user_first_name':
			case 'wp_user_last_name':
			case 'wp_user_display_name':
			case 'wp_user_picture':
			case 'wp_user_meta':
				$map = array(
					'wp_user_id'              => 'id',
					'wp_user_login'           => 'login',
					'wp_user_email'           => 'email',
					'wp_user_url'             => 'url',
					'wp_user_role'            => 'role',
					'wp_user_registered_date' => 'registered_date',
					'wp_user_nicename'        => 'nicename',
					'wp_user_nickname'        => 'nickname',
					'wp_user_description'     => 'description',
					'wp_user_first_name'      => 'first_name',
					'wp_user_last_name'       => 'last_name',
					'wp_user_display_name'    => 'display_name',
					'wp_user_picture'         => 'avatar',
					'wp_user_meta'            => 'meta',
				);
				return self::user_tag( wp_get_current_user(), $map[ $tag ], $arg );

			// Misc
			case 'search_term':
				return self::t( get_search_query() );
			case 'cookie_list':
				return self::h( class_exists( 'SNN_Cookie_Admin' ) ? SNN_Cookie_Admin::list_html() : '' );
			case 'suggested_page':
				// On a page that does not exist: the published page with the most similar address (Redirects works it out).
				$url = is_404() && class_exists( 'SNN_Redirects' ) ? SNN_Redirects::suggested_page() : '';
				if ( '' === $url || 'url' === $arg ) {
					return self::t( $url );
				}
				$title = get_the_title( url_to_postid( $url ) );
				$title = '' !== $title ? $title : $url;
				return 'link' === $arg ? self::h( '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>' ) : self::t( $title );
		}
		return null;
	}

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	private static function t( $text ) {
		return array( (string) $text, false );
	}

	/** A value WordPress saves and gives without a check (meta): HTML as in a post, no scripts. */
	private static function raw( $value ) {
		return self::h( wp_kses_post( self::scalar( $value ) ) );
	}

	private static function h( $html ) {
		return array( (string) $html, true );
	}

	/** "3 days ago", like human_time_diff(). */
	private static function relative( $stamp ) {
		if ( ! $stamp ) {
			return '';
		}
		/* translators: %s: a time span such as "3 days" */
		return sprintf( __( '%s ago', 'snn' ), human_time_diff( $stamp, time() ) );
	}

	/**
	 * Options {site_option:...} may print. Only public settings: never mail addresses, keys or plugin data.
	 * The filter snn/dynamic_data/allowed_options can add more.
	 */
	public static function allowed_options() {
		return (array) apply_filters(
			'snn/dynamic_data/allowed_options',
			array( 'blogname', 'blogdescription', 'home', 'siteurl', 'date_format', 'time_format', 'timezone_string', 'start_of_week', 'posts_per_page', 'WPLANG' )
		);
	}

	/** A field of SNN Settings → Custom Fields, shown by its type; null when there is none of that name. */
	private static function field( $kind, $rest, $id = 0, $sub = '' ) {
		return class_exists( 'SNN_Fields' ) && '' !== $rest ? SNN_Fields::tag( $kind, $rest, $id, $sub ) : null;
	}

	/** A value that is a string or number. Arrays and objects read as empty. */
	private static function scalar( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/** The post's author, or the author of an author archive. */
	private static function author_user( $post ) {
		if ( $post ) {
			$user = get_userdata( (int) $post->post_author );
			return $user ? $user : false;
		}
		$object = get_queried_object();
		return $object instanceof WP_User ? $object : false;
	}

	/** A user's field for a tag. WordPress checks the bio when it is saved; other meta it does not. */
	private static function user_tag( $user, $field, $arg ) {
		$value = self::user_value( $user, $field, $arg );
		return 'description' === $field ? self::h( $value ) : ( 'meta' === $field ? self::raw( $value ) : self::t( $value ) );
	}

	/** One field of a user. Used by the author tags and the logged-in user tags. */
	private static function user_value( $user, $field, $arg ) {
		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return '';
		}
		switch ( $field ) {
			case 'id':
				return (string) $user->ID;
			case 'login':
				return $user->user_login;
			case 'email':
				return $user->user_email;
			case 'url':
				return $user->user_url;
			case 'role':
				return implode( ', ', $user->roles );
			case 'registered_date':
				return mysql2date( '' !== $arg ? $arg : get_option( 'date_format' ), $user->user_registered );
			case 'nicename':
				return $user->user_nicename;
			case 'nickname':
				return self::scalar( get_user_meta( $user->ID, 'nickname', true ) );
			case 'description':
				return (string) get_the_author_meta( 'description', $user->ID );
			case 'first_name':
				return self::scalar( get_user_meta( $user->ID, 'first_name', true ) );
			case 'last_name':
				return self::scalar( get_user_meta( $user->ID, 'last_name', true ) );
			case 'display_name':
				return $user->display_name;
			case 'avatar':
				return (string) get_avatar_url( $user->ID, array( 'size' => ctype_digit( $arg ) ? (int) $arg : 96 ) );
			case 'archive_url':
				return (string) get_author_posts_url( $user->ID, $user->user_nicename );
			case 'meta':
				return '' !== $arg && self::meta_allowed( $arg, 'user' ) ? self::scalar( get_user_meta( $user->ID, $arg, true ) ) : '';
		}
		return '';
	}

	/**
	 * True when a meta tag may print this key. Protected keys (they start with an underscore, or a plugin marks them
	 * protected) are never printed: they hold the site's own data, not content. For a user, a key that holds access
	 * (capabilities, user level, session tokens) or names a password, token, secret or key is refused as well, since
	 * the author tags print another person's meta on a public page. The filter snn/dynamic_data/meta_allowed can open
	 * or close a key ($allowed, $key, $type: post, term or user).
	 */
	public static function meta_allowed( $key, $type ) {
		$key = (string) $key;
		$ok  = '' !== $key && ! is_protected_meta( $key, $type );
		if ( $ok && 'user' === $type ) {
			// wp_capabilities and wp_2_capabilities alike: the table prefix comes first, so the ends are matched.
			$ok = ! preg_match( '/capabilities$|user_level$|session_tokens|pass|token|secret|(^|_)keys?($|_)/i', $key );
		}
		return (bool) apply_filters( 'snn/dynamic_data/meta_allowed', $ok, $key, $type );
	}

	/** {format_date:2026-01-31 @from:Y-m-d @to:d/m/Y}: read the date, print it in the new format. */
	private static function format_date( $date, array $mods ) {
		if ( '' === $date ) {
			return '';
		}
		$to = isset( $mods['to'] ) && '' !== $mods['to'] ? $mods['to'] : get_option( 'date_format' );
		if ( ! empty( $mods['from'] ) ) {
			$parsed = DateTime::createFromFormat( $mods['from'], $date, wp_timezone() );
			if ( ! $parsed ) {
				return '';
			}
			$stamp = $parsed->getTimestamp();
		} else {
			$stamp = strtotime( $date );
			if ( false === $stamp ) {
				return '';
			}
		}
		return wp_date( $to, $stamp );
	}

	/* ------------------------------------------------------------------
	 * REST: the editor's preview of a field
	 * ---------------------------------------------------------------- */

	public static function register_routes() {
		register_rest_route(
			self::REST_NS,
			'/dynamic-data/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_preview' ),
				'permission_callback' => array( __CLASS__, 'can_preview' ),
				'args'                => array(
					'text'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'post_id' => SNN_Block_Preview::POST_ID,
				),
			)
		);
	}

	public static function can_preview( WP_REST_Request $request ) {
		if ( '' !== SNN_Block_Preview::template_slug( $request['post_id'] ) ) {
			return current_user_can( 'edit_theme_options' );
		}
		$post_id = (int) $request['post_id'];
		if ( $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		}
		return current_user_can( 'edit_posts' );
	}

	public static function rest_preview( WP_REST_Request $request ) {
		$text = SNN_Block_Preview::as_shown( $request['post_id'], function () use ( $request ) {
			return self::render( (string) $request['text'], array( 'post_id' => (int) get_the_ID() ), 'plain' );
		} );
		return rest_ensure_response( array( 'text' => $text ) );
	}
}

SNN_Dynamic_Data::init();

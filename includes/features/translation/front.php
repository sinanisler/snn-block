<?php
/**
 * The website in another language.
 *
 * /de/about/ is read as /about/ (the prefix is taken off before WordPress routes the request), and while it is shown
 * the published German texts are put in place of the source's, the locale is German (so every theme and plugin text
 * with a .mo file is German by itself) and the page's own links get the /de/ prefix.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Front {

	/** The language of this request; '' = the source language. */
	private static $lang = '';
	/** A translator's preview: unpublished work is shown. */
	private static $preview = false;
	/** Untranslated theme and plugin texts of this request; after links(), only those the page shows. */
	private static $found = array();
	private static $printed = false;
	/** True while the admin bar is built: its labels are not the website's. */
	private static $paused = false;
	/** The locale of the admin bar meanwhile. */
	private static $tools = '';
	/** A request of a page that is already shown (background()). */
	private static $background = false;
	/** The languages to go back to (enter()). */
	private static $stack = array();

	public static function lang() {
		return self::$lang;
	}

	/** Splits a request URI: array( language or '', the URI without the prefix ). */
	public static function parse( $uri, $home_path, array $codes ) {
		$base = rtrim( (string) $home_path, '/' );
		if ( ! $codes || ! preg_match( '#^' . preg_quote( $base, '#' ) . '/(' . implode( '|', array_map( 'preg_quote', $codes ) ) . ')(?=/|\?|$)(.*)$#s', (string) $uri, $m ) ) {
			return array( '', $uri );
		}
		return array( $m[1], $base . '/' . ltrim( $m[2], '/' ) );
	}

	/** An address of this site in a language ('' = source). Files, the admin and other sites stay as they are. */
	public static function url( $url, $lang ) {
		$home = untrailingslashit( get_option( 'home' ) );
		$path = (string) wp_parse_url( $home, PHP_URL_PATH );
		if ( 0 === strpos( $url, $home ) ) {
			$rest = substr( $url, strlen( $home ) );
		} elseif ( '/' === ( $url[0] ?? '' ) && '/' !== ( $url[1] ?? '' ) && 0 === strpos( $url, $path . '/' ) ) {
			$home = $path;
			$rest = substr( $url, strlen( $path ) );
		} else {
			return $url;
		}
		if ( '' !== $rest && ! in_array( $rest[0], array( '/', '?', '#' ), true ) ) {
			return $url; // Another folder that merely starts alike.
		}
		// Only the languages in use are prefixes: a page may well be called /it/.
		$codes = array_keys( SNN_TR_Languages::targets() );
		$had   = '';
		if ( $codes && preg_match( '#^/(' . implode( '|', $codes ) . ')(?=/|\?|\#|$)#', $rest, $m ) ) {
			$had  = $m[1];
			$rest = substr( $rest, strlen( $m[0] ) );
		}
		$end   = strcspn( $rest, '?#' );
		$clean = substr( $rest, 0, $end );
		if ( preg_match( '#^/(wp-admin|wp-content|wp-includes|wp-json)(/|$)|\.[a-z0-9]{2,5}$#i', $clean ) ) {
			return $url;
		}
		$clean = '' !== $had ? SNN_TR_Paths::from( $clean, $had ) : $clean;
		$rest  = ( '' !== $lang ? SNN_TR_Paths::to( $clean, $lang ) : $clean ) . substr( $rest, $end );
		return $home . ( '' !== $lang ? '/' . $lang : '' ) . ( '' !== $rest ? $rest : '/' );
	}

	public static function boot() {
		add_action( 'wp_head', array( __CLASS__, 'alternates' ), 2 );
		add_action( 'wp_footer', array( __CLASS__, 'switcher' ) );
		add_shortcode( 'snn_languages', array( __CLASS__, 'shortcode' ) );

		$codes = array_keys( SNN_TR_Languages::targets() );
		if ( ! $codes || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$asked = wp_unslash( $_SERVER['REQUEST_URI'] );
		$home  = (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		list( $lang, $uri ) = is_admin() ? array( '', '' ) : self::parse( $asked, $home, $codes );
		if ( '' === $lang ) {
			$lang = self::background( $asked, $home, $codes );
			if ( '' !== $lang ) {
				self::$background = true;
				self::activate( $lang );
			} elseif ( ! is_admin() ) {
				self::tidy( $asked, $home, $codes );
				add_action( 'template_redirect', array( __CLASS__, 'own_prefix' ), 1 );
			}
			return;
		}
		self::tidy( $asked, $home, $codes );
		$base = rtrim( $home, '/' );
		$path = substr( (string) strtok( $uri, '?' ), strlen( $base ) );
		$uri  = $base . SNN_TR_Paths::from( $path, $lang ) . substr( $uri, strlen( $base . $path ) );
		$_SERVER['REQUEST_URI'] = wp_slash( $uri );
		self::activate( $lang );
	}

	/**
	 * Requests a page makes after it loaded (cart, checkout, filters, forms, a comment) have no language in their address:
	 * they get the one of the page they come from. Not those of the editor, which reads and writes the source.
	 */
	public static function background( $uri, $home_path, array $codes ) {
		$path = (string) strtok( $uri, '?' );
		$is   = ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || str_ends_with( $path, '/wp-comments-post.php' ) || isset( $_GET['wc-ajax'] ) || isset( $_GET['rest_route'] )
			|| false !== strpos( $path, rtrim( $home_path, '/' ) . '/' . rest_get_url_prefix() . '/' );
		$from = $is && isset( $_SERVER['HTTP_REFERER'] ) ? wp_parse_url( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : array();
		if ( empty( $from['path'] ) || ( $from['host'] ?? '' ) !== wp_parse_url( get_option( 'home' ), PHP_URL_HOST ) || 'edit' === ( $_GET['context'] ?? '' ) ) {
			return '';
		}
		return self::parse( $from['path'], $home_path, $codes )[0];
	}

	/** One address a page: /DE/, /de and /de/de/ lead to /de/, /de/about/ to /de/ueber-uns/. */
	private static function tidy( $uri, $home_path, array $codes ) {
		$base = rtrim( $home_path, '/' );
		if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) || ! preg_match( '#^' . preg_quote( $base, '#' ) . '/(' . implode( '|', $codes ) . ')(?:/\\1(?=/|\\?|$))*(?=/|\\?|$)(.*)$#is', $uri, $m ) ) {
			return;
		}
		$lang  = strtolower( $m[1] );
		$rest  = '/' . ltrim( $m[2], '/' );
		$end   = strcspn( $rest, '?' );
		// /de/about/ and a former address lead to the page's address now.
		$right = $base . '/' . $lang . SNN_TR_Paths::to( SNN_TR_Paths::from( substr( $rest, 0, $end ), $lang ), $lang ) . substr( $rest, $end );
		if ( $right !== $uri && rawurldecode( $right ) !== rawurldecode( $uri ) ) {
			wp_safe_redirect( $right, 301 );
			exit;
		}
	}

	/** /en/about/ on an English website: its own language has no prefix. Only when no page has that address. */
	public static function own_prefix() {
		$own = SNN_TR_Languages::settings()['default'];
		list( $lang, $uri ) = self::parse( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), wp_parse_url( get_option( 'home' ), PHP_URL_PATH ), array( $own ) );
		if ( is_404() && '' !== $lang ) {
			wp_safe_redirect( $uri, 301 );
			exit;
		}
	}

	/** Shows the rest of this request in a language. */
	public static function activate( $lang ) {
		self::$lang = $lang;
		// A page cache that keys on the address without the prefix would show this language to everyone: no caching.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		self::hooks();
		self::load_texts();
	}

	/** Another language for a while ('' = source), for an email; leave() ends it. */
	public static function enter( $lang ) {
		self::$stack[] = self::$lang;
		self::$lang    = $lang;
		self::hooks();
		self::load_texts();
	}

	public static function leave() {
		if ( self::$stack ) {
			self::$lang = array_pop( self::$stack );
			self::load_texts();
		}
	}

	/** Every callback does nothing while the language is the source's. */
	private static function hooks() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		// After WordPress's own switcher (10).
		add_filter( 'locale', array( __CLASS__, 'locale' ), 99 );
		add_filter( 'determine_locale', array( __CLASS__, 'locale' ), 99 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'canonical' ) );
		add_filter( 'wp_redirect', array( __CLASS__, 'canonical' ) );
		foreach ( self::$background ? array( 'post_link', 'post_type_link', 'term_link' ) : array() as $hook ) {
			add_filter( $hook, array( __CLASS__, 'canonical' ) ); // In a page, links() does it.
		}
		add_filter( 'page_link', array( __CLASS__, 'page_link' ), 10, 2 );
		foreach ( array( 'woocommerce_get_checkout_order_received_url', 'woocommerce_get_checkout_payment_url', 'woocommerce_get_return_url', 'woocommerce_get_endpoint_url' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'canonical' ) );
		}
		add_filter( 'posts_search', array( __CLASS__, 'search' ), 10, 2 );
		add_filter( 'render_block_data', array( __CLASS__, 'navigation' ) );
		add_filter( 'get_pages', array( __CLASS__, 'page_list' ) );
		SNN_TR_Lists::front();
		SNN_TR_Fields::front();
		add_action( 'init', array( __CLASS__, 'preview_check' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'buffer' ), 100 );

		add_filter( 'the_content', array( __CLASS__, 'content' ), 1 );
		add_filter( 'content_pagination', array( __CLASS__, 'pages' ), 10, 2 );
		add_filter( 'the_title', array( __CLASS__, 'post_title' ), 1, 2 );
		add_filter( 'single_post_title', array( __CLASS__, 'single_title' ), 10, 2 );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'excerpt' ), 1, 2 );
		add_filter( 'get_post_metadata', array( __CLASS__, 'meta' ), 10, 4 );
		add_filter( 'pre_render_block', array( __CLASS__, 'pattern' ), 10, 2 );
		add_filter( 'the_posts', array( __CLASS__, 'templates' ) );
		add_filter( 'snn_component_blocks', array( __CLASS__, 'component' ), 10, 2 );
		add_filter( 'snn_component_props', array( __CLASS__, 'variants' ), 10, 2 );
		add_filter( 'option_snn_cookie_settings_options', array( __CLASS__, 'cookie_banner' ) );
		add_filter( 'woocommerce_short_description', array( __CLASS__, 'short_description' ), 1 );
		foreach ( array( 'name', 'description', 'short_description' ) as $field ) {
			add_filter( 'woocommerce_product_get_' . $field, array( __CLASS__, 'product' ), 10, 2 );
		}
		add_filter( 'pre_option_blogname', array( __CLASS__, 'site_option' ), 10, 2 );
		add_filter( 'pre_option_blogdescription', array( __CLASS__, 'site_option' ), 10, 2 );
		add_filter( 'gettext', array( __CLASS__, 'gettext' ), 20, 3 );
		add_filter( 'gettext_with_context', array( __CLASS__, 'gettext_context' ), 20, 4 );
		add_filter( 'ngettext', array( __CLASS__, 'ngettext' ), 20, 5 );
		add_filter( 'ngettext_with_context', array( __CLASS__, 'ngettext_context' ), 20, 6 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'shutdown', array( __CLASS__, 'keep_found' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'pause' ), -9999 );
		add_action( 'wp_after_admin_bar_render', array( __CLASS__, 'resume' ) );
	}

	/**
	 * WordPress and the plugins loaded their texts before the theme, in the site's language. They are loaded again in this
	 * one, with the names of days and months and the writing direction (as WP_Locale_Switcher does).
	 */
	private static function load_texts() {
		$locale = determine_locale();
		load_default_textdomain( $locale );
		foreach ( array_keys( (array) ( $GLOBALS['l10n'] ?? array() ) ) as $domain ) {
			if ( 'default' !== $domain ) {
				unload_textdomain( $domain, true );
				get_translations_for_domain( $domain );
			}
		}
		$GLOBALS['wp_locale'] = new WP_Locale();
		WP_Translation_Controller::get_instance()->set_locale( $locale );
		if ( '' !== self::$lang ) {
			// Also right without the language pack, which is where WordPress reads it.
			$GLOBALS['wp_locale']->text_direction = SNN_TR_Languages::catalog()[ self::$lang ][2] ? 'rtl' : 'ltr';
		}
	}

	/** The admin bar is a tool of the person who edits: it speaks their language, not the page's. */
	public static function pause() {
		if ( ! self::$paused ) {
			// Not get_user_locale(): without a choice of the user's it asks the filter this class is in.
			$own          = (string) get_user_meta( get_current_user_id(), 'locale', true );
			$own          = '' !== $own ? $own : (string) get_option( 'WPLANG' );
			self::$tools  = '' !== $own ? $own : 'en_US';
			switch_to_locale( self::$tools );
			self::$paused = true;
		}
	}

	public static function resume() {
		if ( self::$paused ) {
			self::$paused = false;
			restore_previous_locale();
			self::load_texts();
		}
	}

	public static function locale( $locale = '' ) {
		if ( self::$paused ) {
			return self::$tools;
		}
		if ( '' === self::$lang ) {
			// The source language on purpose (enter()), or nothing of ours.
			$site = (string) get_option( 'WPLANG' );
			return self::$stack ? ( '' !== $site ? $site : 'en_US' ) : $locale;
		}
		return SNN_TR_Languages::catalog()[ self::$lang ][1];
	}

	public static function canonical( $url ) {
		return $url && '' !== self::$lang ? self::url( $url, self::$lang ) : $url;
	}

	/** The shop's pages are also linked by its scripts, which links() does not see. */
	public static function page_link( $url, $id = 0 ) {
		static $shop = null;
		if ( null === $shop ) {
			$shop = function_exists( 'wc_get_page_id' ) ? array_map( 'wc_get_page_id', array( 'cart', 'checkout', 'myaccount', 'terms' ) ) : array();
		}
		return self::$background || in_array( (int) $id, $shop, true ) ? self::canonical( $url ) : $url;
	}

	/** A search also finds the words of the published translations. */
	public static function search( $sql, $query ) {
		global $wpdb;
		$terms = (array) $query->get( 'search_terms' );
		if ( '' === self::$lang || '' === trim( (string) $sql ) || ! $terms ) {
			return $sql;
		}
		$all = array();
		foreach ( $terms as $term ) {
			$not   = '-' === ( $term[0] ?? '' ) && strlen( $term ) > 1;
			$all[] = $wpdb->prepare( $not ? 'snn_x.meta_value NOT LIKE %s' : 'snn_x.meta_value LIKE %s', '%' . $wpdb->esc_like( $not ? substr( $term, 1 ) : $term ) . '%' );
		}
		$found = $wpdb->prepare( "EXISTS ( SELECT 1 FROM {$wpdb->postmeta} snn_x WHERE snn_x.post_id = {$wpdb->posts}.ID AND snn_x.meta_key = %s", SNN_TR_Store::INDEX . self::$lang ) . ' AND ' . implode( ' AND ', $all ) . ' )';
		$open  = is_user_logged_in() ? '' : " AND {$wpdb->posts}.post_password = ''";
		return ' AND ( ( 1=1 ' . $sql . " ) OR ( $found$open ) ) ";
	}

	/** The menu of a Navigation block is a post, read without a filter: the block gets its translated entries instead. */
	public static function navigation( $block ) {
		if ( 'core/navigation' !== ( $block['blockName'] ?? '' ) ) {
			return $block;
		}
		$ref  = (int) ( $block['attrs']['ref'] ?? 0 );
		$post = $ref ? get_post( $ref ) : null;
		if ( ! $ref && empty( $block['innerBlocks'] ) && class_exists( 'WP_Navigation_Fallback' ) ) {
			$post = WP_Navigation_Fallback::get_fallback(); // The one WordPress would show.
		}
		if ( ! $post || 'publish' !== $post->post_status || ! self::map( $post->ID ) ) {
			return $block;
		}
		$inner = array_values( array_filter( parse_blocks( self::translate_content( $post->post_content, $post->ID ) ), function ( $b ) {
			return ! empty( $b['blockName'] );
		} ) );
		if ( $inner ) {
			unset( $block['attrs']['ref'] );
			$block['attrs']['ariaLabel'] = $block['attrs']['ariaLabel'] ?? $post->post_title;
			$block['innerBlocks']        = $inner;
			$block['innerContent']       = array_fill( 0, count( $inner ), null );
		}
		return $block;
	}

	/** The Page List block prints the titles of the posts themselves. */
	public static function page_list( $pages ) {
		foreach ( is_array( $pages ) ? $pages : array() as $i => $page ) {
			$new = $page instanceof WP_Post ? self::field( '', $page->ID, 'post:title' ) : '';
			if ( '' !== $new ) {
				$pages[ $i ]             = clone $page;
				$pages[ $i ]->post_title = $new;
			}
		}
		return $pages;
	}

	public static function preview_check() {
		$nonce = isset( $_GET['snn_tr_preview'] ) ? sanitize_text_field( wp_unslash( $_GET['snn_tr_preview'] ) ) : '';
		if ( $nonce && wp_verify_nonce( $nonce, 'snn_tr_preview' ) && SNN_TR_Review::may() ) {
			self::$preview = true;
			nocache_headers();
			add_filter( 'show_admin_bar', '__return_false' );
			add_action( 'wp_footer', array( __CLASS__, 'preview_script' ), 99 );
			add_action( 'wp_head', function () {
				echo '<style>.snn-cookie-banner,.snn-cookie-overlay{display:none!important}</style>'; // Covers the texts one translates.
			}, 99 );
			add_filter( 'render_block_snn/component', array( __CLASS__, 'mark_instance' ), 10, 2 );
		}
	}

	/** The translations to show for a document (published, or the work in a preview). */
	public static function map( $doc ) {
		static $cache = array();
		if ( '' === self::$lang ) {
			return array();
		}
		$id = self::$lang . '|' . $doc . '|' . (int) self::$preview;
		if ( ! isset( $cache[ $id ] ) ) {
			// Empty while loading: reading the source (its meta, its labels) asks for this map again and must get the source.
			$cache[ $id ] = array();
			$cache[ $id ] = self::$preview && SNN_TR_Store::can( $doc ) ? SNN_TR_Store::targets( $doc, self::$lang ) : SNN_TR_Store::live( $doc, self::$lang );
		}
		return $cache[ $id ];
	}

	private static function translate_content( $content, $doc ) {
		$map = self::map( $doc );
		return $map ? serialize_blocks( SNN_TR_Document::apply( parse_blocks( $content ), $map ) ) : $content;
	}

	public static function content( $content ) {
		$post = get_post();
		if ( $post && $content === $post->post_content && ! post_password_required( $post ) ) {
			return self::translate_content( $content, $post->ID );
		}
		return $content;
	}

	/** A post split with page breaks (or a "more" tag) reaches the_content in parts: they are cut from the translation. */
	public static function pages( $pages, $post ) {
		if ( ! $post instanceof WP_Post || ( count( $pages ) < 2 && false === strpos( $post->post_content, '<!--more' ) ) || ! self::map( $post->ID ) || post_password_required( $post ) ) {
			return $pages;
		}
		$copy               = clone $post;
		$copy->post_content = self::translate_content( $post->post_content, $post->ID );
		remove_filter( 'content_pagination', array( __CLASS__, 'pages' ) );
		$parts = ( new WP_Query() )->generate_postdata( $copy );
		add_filter( 'content_pagination', array( __CLASS__, 'pages' ), 10, 2 );
		return $parts ? $parts['pages'] : $pages;
	}

	/** The text an excerpt is cut from: the post's own excerpt or its content, in the language. */
	public static function source( WP_Post $post ) {
		return '' !== $post->post_excerpt ? self::field( $post->post_excerpt, $post->ID, 'post:excerpt' ) : self::translate_content( $post->post_content, $post->ID );
	}

	private static function field( $value, $post_id, $key ) {
		$map = $post_id ? self::map( (int) $post_id ) : array();
		return ! empty( $map[ $key ] ) ? $map[ $key ] : $value;
	}

	public static function post_title( $title, $post_id = 0 ) {
		$new  = self::field( '', $post_id, 'post:title' );
		$post = '' !== $new ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return $title;
		}
		// WordPress has put "Protected:" or "Private:" in front already.
		$own = $post->post_title;
		return '' !== $own && $title !== $own && str_ends_with( (string) $title, $own ) ? substr( $title, 0, -strlen( $own ) ) . $new : $new;
	}

	public static function single_title( $title, $post = null ) {
		return $post ? self::field( $title, $post->ID, 'post:title' ) : $title;
	}

	public static function excerpt( $excerpt, $post = null ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return $excerpt;
		}
		if ( '' === trim( (string) $excerpt ) && ! post_password_required( $post ) && self::map( $post->ID ) ) {
			// WordPress would cut one from the source's content.
			$copy               = clone $post;
			$copy->post_content = self::translate_content( $post->post_content, $post->ID );
			return wp_trim_excerpt( '', $copy );
		}
		return self::field( $excerpt, $post->ID, 'post:excerpt' );
	}

	/** WooCommerce prints the short description from the post itself. */
	public static function short_description( $text ) {
		$post = get_post();
		return $post && $text === $post->post_excerpt ? self::field( $text, $post->ID, 'post:excerpt' ) : $text;
	}

	/** Product names and descriptions that WooCommerce reads from the product (lists, cart). */
	public static function product( $value, $product ) {
		$id = $product->get_id();
		if ( ! $id || ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		switch ( current_filter() ) {
			case 'woocommerce_product_get_name':
				return self::field( $value, $id, 'post:title' );
			case 'woocommerce_product_get_short_description':
				return self::field( $value, $id, 'post:excerpt' );
		}
		return self::translate_content( $value, $id );
	}

	public static function meta( $value, $post_id, $key, $single ) {
		if ( ! in_array( $key, array( '_snn_seo_title', '_snn_seo_description', '_snn_seo_social_title', '_snn_seo_social_description' ), true ) ) {
			return $value;
		}
		$map = self::map( (int) $post_id );
		if ( empty( $map[ 'meta:' . $key ] ) ) {
			return $value;
		}
		return $single ? $map[ 'meta:' . $key ] : array( $map[ 'meta:' . $key ] );
	}

	/**
	 * Saved templates, headers and footers: WordPress queries their posts and prints them itself, so their content is
	 * translated in the query's result. In copies: the post cache keeps the source.
	 */
	public static function templates( $posts ) {
		foreach ( is_array( $posts ) ? $posts : array() as $i => $post ) {
			if ( $post instanceof WP_Post && in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) && self::map( $post->ID ) ) {
				$original = array( $post );
				update_post_cache( $original );
				$posts[ $i ]               = clone $post;
				$posts[ $i ]->post_content = self::translate_content( $post->post_content, $post->ID );
			}
		}
		return $posts;
	}

	public static function variants( $props, $id ) {
		$map = self::map( (int) $id );
		return $map ? SNN_TR_Document::apply_variants( $props, $map ) : $props;
	}

	public static function cookie_banner( $options ) {
		$map = is_array( $options ) ? self::map( 'site' ) : array();
		return $map ? SNN_TR_Store::cookie_banner(
			$options,
			function ( $key, $type, $value ) use ( $map ) {
				$new = $map[ $key ] ?? '';
				return '' === $new ? null : ( 'rich' === $type ? SNN_TR_Text::join( $new, $value ) : $new );
			}
		) : $options;
	}

	/** Synced patterns are posts of their own, rendered here in the language. */
	public static function pattern( $pre, $block ) {
		static $inside = array();
		$post = null;
		if ( 'core/block' === $block['blockName'] && ! empty( $block['attrs']['ref'] ) ) {
			$post = get_post( (int) $block['attrs']['ref'] );
		}
		if ( null !== $pre || ! $post || 'publish' !== $post->post_status || isset( $inside[ $post->ID ] ) || ! self::map( $post->ID ) ) {
			return $pre;
		}
		$inside[ $post->ID ] = true;
		$html                = do_blocks( self::translate_content( $post->post_content, $post->ID ) );
		unset( $inside[ $post->ID ] );
		return $html;
	}

	public static function component( $blocks, $id ) {
		$map = self::map( (int) $id );
		return $map ? SNN_TR_Document::apply( $blocks, $map ) : $blocks;
	}

	public static function site_option( $pre, $option ) {
		$map = self::map( 'site' );
		return ! empty( $map[ $option ] ) ? $map[ $option ] : $pre;
	}

	private static function string( $translation, $text, $domain, $context = '' ) {
		static $busy = false;
		// WordPress's own texts come from its language packs.
		if ( $busy || 'default' === $domain || '' === self::$lang ) {
			return $translation;
		}
		$busy = true;
		$key  = SNN_TR_Store::string_key( $domain, $context, $text );
		$map  = self::map( 'strings' );
		// A plugin or theme translated as a whole (bundles.php) has the last word on its texts.
		$own  = ( ! empty( $map[ $key ] ) || $translation === $text ) && SNN_TR_Files::has( $domain, $context, $text, self::$lang );
		if ( $own ) {
			$busy = false;
			return $translation;
		}
		if ( ! empty( $map[ $key ] ) ) {
			$html        = SNN_TR_Text::join( $map[ $key ], $text );
			$translation = null !== $html ? $html : $translation;
		} elseif ( ! self::$paused && $translation === $text && SNN_TR_Text::has_words( $text ) ) {
			self::$found[ $key ] = array( $domain, $context, $text );
		}
		$busy = false;
		return $translation;
	}

	public static function gettext( $translation, $text, $domain ) {
		return self::string( $translation, $text, $domain );
	}

	public static function gettext_context( $translation, $text, $context, $domain ) {
		return self::string( $translation, $text, $domain, $context );
	}

	public static function ngettext( $translation, $single, $plural, $number, $domain ) {
		return self::string( $translation, 1 === (int) $number ? $single : $plural, $domain );
	}

	public static function ngettext_context( $translation, $single, $plural, $number, $context, $domain ) {
		return self::string( $translation, 1 === (int) $number ? $single : $plural, $domain, $context );
	}

	/**
	 * The texts a visitor can read in the page: whole text pieces and label attributes. Most translation calls of a
	 * request are admin labels that are never shown, and listing those would bury the few that matter.
	 */
	public static function printed( array $found, $html ) {
		$html  = (string) preg_replace( '#<(script|style|template)\b.*?</\1>#is', '', (string) $html );
		$nodes = preg_split( '/<[^>]*>/', $html );
		preg_match_all( '/\s(?:title|alt|aria-label|placeholder|value)=(["\'])(.*?)\1/is', $html, $m );
		$clean = function ( $v ) {
			return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		};
		$nodes = array_flip( array_filter( array_map( $clean, array_merge( $nodes, $m[2] ) ), 'strlen' ) );
		$all   = $clean( wp_strip_all_tags( $html ) );
		return array_filter(
			$found,
			function ( $row ) use ( $nodes, $all, $clean ) {
				$text = $clean( wp_strip_all_tags( $row[2] ) );
				if ( wp_strip_all_tags( $row[2] ) !== $row[2] ) {
					return false !== strpos( $all, $text ); // With markup inside, it spans several pieces.
				}
				if ( isset( $nodes[ $text ] ) ) {
					return true;
				}
				$parts = preg_split( SNN_TR_Text::PRINTF, $text );
				if ( count( $parts ) < 2 || mb_strlen( implode( '', $parts ) ) < 4 ) {
					return false;
				}
				$pattern = '/^' . implode( '.+?', array_map( function ( $p ) { return preg_quote( $p, '/' ); }, $parts ) ) . '$/u';
				return (bool) preg_grep( $pattern, array_map( 'strval', array_keys( $nodes ) ) );
			}
		);
	}

	/** Texts without a translation are listed in the editor, but only from the visits of people who can edit. */
	public static function keep_found() {
		if ( ! self::$printed || ! self::$found || ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$all = (array) get_option( SNN_TR_Store::FOUND, array() );
		$new = array_diff_key( self::$found, $all );
		if ( $new ) {
			update_option( SNN_TR_Store::FOUND, array_slice( $all + $new, 0, SNN_TR_Store::MAX_FOUND, true ), false );
		}
	}

	/** A page nobody has published in this language yet shows the source: search engines should skip it. */
	public static function robots( $robots ) {
		if ( is_singular() && ! SNN_TR_Store::is_live( get_queried_object_id(), self::$lang ) ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}

	public static function buffer() {
		if ( ! is_feed() && ! is_robots() && ! is_trackback() ) {
			ob_start( array( __CLASS__, 'links' ) );
		}
	}

	/** Links and forms of the page stay in the language. */
	public static function links( $html ) {
		$tags      = new WP_HTML_Tag_Processor( $html );
		$live_page = ! is_singular() || SNN_TR_Store::is_live( get_queried_object_id(), self::$lang );
		while ( $tags->next_tag() ) {
			$tag  = $tags->get_tag();
			$name = 'A' === $tag ? 'href' : ( 'FORM' === $tag ? 'action' : '' );
			if ( 'LINK' === $tag && $live_page && 'canonical' === $tags->get_attribute( 'rel' ) ) {
				$name = 'href';
			}
			if ( '' === $name || null !== $tags->get_attribute( 'data-snn-lang' ) || ( 'A' === $tag && 'alternate' === $tags->get_attribute( 'rel' ) && null !== $tags->get_attribute( 'lang' ) ) ) {
				continue;
			}
			$url = $tags->get_attribute( $name );
			if ( is_string( $url ) && '' !== $url ) {
				$tags->set_attribute( $name, self::url( $url, self::$lang ) );
			}
		}
		if ( current_user_can( 'edit_others_posts' ) ) {
			self::$found   = self::printed( self::$found, $html );
			self::$printed = true;
		}
		return $tags->get_updated_html();
	}

	/** The address of the current page without a language. */
	private static function here( $clean = false ) {
		$home = wp_parse_url( get_option( 'home' ) );
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$port = isset( $home['port'] ) ? ':' . $home['port'] : '';
		$uri  = remove_query_arg( 'snn_tr_preview', $uri );
		if ( $clean && isset( $GLOBALS['wp'] ) ) {
			// Only what chooses the page (?s=, ?p=): search engines get no campaign or click IDs.
			$uri = remove_query_arg( array_diff( array_map( 'strval', array_keys( $_GET ) ), $GLOBALS['wp']->public_query_vars ), $uri );
		}
		return $home['scheme'] . '://' . $home['host'] . $port . $uri;
	}

	/** This page in a language ('' = source), whether it is translated or not: for the admin bar. */
	public static function address( $lang ) {
		return self::url( self::here(), $lang );
	}

	/** The languages this page can be read in: code => address. */
	private static function versions( $clean = false ) {
		$targets = SNN_TR_Languages::targets();
		if ( ! $targets ) {
			return array();
		}
		$here = self::here( $clean );
		$here = $clean ? (string) apply_filters( 'snn_tr_alternates_of', $here ) : $here;
		$out  = array( SNN_TR_Languages::settings()['default'] => self::url( $here, '' ) );
		foreach ( array_keys( $targets ) as $code ) {
			if ( ! is_singular() || SNN_TR_Store::is_live( get_queried_object_id(), $code ) ) {
				$out[ $code ] = self::url( $here, $code );
			}
		}
		return $out;
	}

	public static function alternates() {
		$versions = self::versions( true );
		if ( count( $versions ) < 2 || is_404() ) {
			return;
		}
		foreach ( $versions as $code => $url ) {
			printf( '<link rel="alternate" hreflang="%s" href="%s">' . "\n", esc_attr( $code ), esc_url( $url ) );
		}
		printf( '<link rel="alternate" hreflang="x-default" href="%s">' . "\n", esc_url( reset( $versions ) ) );
	}

	/** [snn_languages look="codes|names|menu"]; without it as set under Settings. */
	public static function shortcode( $atts ) {
		return self::switcher_html( (string) ( is_array( $atts ) ? $atts['look'] ?? '' : '' ) );
	}

	public static function switcher_html( $look = '' ) {
		$look     = in_array( $look, SNN_TR_Languages::LOOKS, true ) ? $look : SNN_TR_Languages::settings()['look'];
		$versions = self::versions();
		if ( count( $versions ) < 2 ) {
			return '';
		}
		$current = '' !== self::$lang ? self::$lang : SNN_TR_Languages::settings()['default'];
		$out     = '';
		foreach ( $versions as $code => $url ) {
			$name = SNN_TR_Languages::catalog()[ $code ][0];
			$out .= sprintf(
				'<a data-snn-lang="%1$s" hreflang="%1$s" lang="%1$s" href="%2$s" title="%3$s"%4$s>%5$s</a>',
				esc_attr( $code ),
				esc_url( $url ),
				esc_attr( $name ),
				$code === $current ? ' aria-current="true"' : '',
				esc_html( 'codes' === $look ? strtoupper( $code ) : $name )
			);
		}
		// :where() has no weight, so any style of the website wins.
		static $styled = false;
		$style  = $styled ? '' : '<style>:where(.snn-languages){display:flex;flex-wrap:wrap;gap:.25em .75em}:where(.snn-languages a[aria-current]){font-weight:700}</style>';
		$styled = true;
		if ( 'menu' === $look ) {
			static $menu = false;
			$style .= $menu ? '' : '<style>:where(.snn-languages-menu){position:relative;display:inline-block}:where(.snn-languages-menu summary){cursor:pointer;list-style:none;padding:.4em .8em}:where(.snn-languages-menu summary)::-webkit-details-marker{display:none}:where(.snn-languages-menu summary)::after{content:"";display:inline-block;width:.4em;height:.4em;margin-inline-start:.6em;vertical-align:.2em;border:solid currentColor;border-width:0 1.5px 1.5px 0;transform:rotate(45deg)}:where(.snn-languages-menu .snn-languages){position:absolute;inset-inline-start:0;top:100%;z-index:10;flex-direction:column;gap:0;min-width:100%;background:#fff;color:#1e1e1e;border:1px solid #e0e0e0}:where(.snn-languages-menu .snn-languages a){padding:.6em .9em;color:inherit;text-decoration:none;white-space:nowrap}</style>'
				. '<script>document.addEventListener("click",function(e){document.querySelectorAll(".snn-languages-menu[open]").forEach(function(d){d.contains(e.target)||(d.open=false)})});document.addEventListener("keydown",function(e){"Escape"===e.key&&document.querySelectorAll(".snn-languages-menu[open]").forEach(function(d){d.open=false;d.firstElementChild.focus()})})</script>';
			$menu   = true;
			return $style . '<details class="snn-languages-menu"><summary><span lang="' . esc_attr( $current ) . '">' . esc_html( SNN_TR_Languages::catalog()[ $current ][0] ) . '</span></summary><nav class="snn-languages" aria-label="' . esc_attr__( 'Language', 'snn' ) . '">' . $out . '</nav></details>';
		}
		return $style . '<nav class="snn-languages" aria-label="' . esc_attr__( 'Language', 'snn' ) . '">' . $out . '</nav>';
	}

	public static function switcher() {
		if ( ! SNN_TR_Languages::settings()['switcher'] || self::$preview ) {
			return;
		}
		$html = self::switcher_html();
		if ( '' === $html ) {
			return;
		}
		echo '<style>.snn-languages-floating{position:fixed;left:16px;bottom:16px;z-index:999}.snn-languages-floating .snn-languages{display:flex;gap:2px;padding:4px;background:#fff;border:1px solid #e0e0e0}.snn-languages-floating a{padding:6px 10px;font:600 12px/1 sans-serif;color:#1e1e1e;text-decoration:none}.snn-languages-floating a[aria-current]{background:#1e1e1e;color:#fff}.snn-languages-floating .snn-languages-menu{background:#fff;border:1px solid #e0e0e0;font:600 13px/1.2 sans-serif;color:#1e1e1e}.snn-languages-floating .snn-languages-menu summary{padding:10px 14px}.snn-languages-floating .snn-languages-menu .snn-languages{top:auto;bottom:calc(100% + 4px);left:-1px;padding:0;gap:0}.snn-languages-floating .snn-languages-menu a{padding:12px 14px;font-size:13px}</style>';
		echo '<div class="snn-languages-floating">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built above.
	}

	/** In the preview, every element of a component knows the blocks it was made by: the inner one first. */
	public static function mark_instance( $html, $block ) {
		$id = $block['attrs']['htmlId'] ?? '';
		if ( '' === $id ) {
			return $html;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$tags->set_attribute( 'data-snn-in', trim( $tags->get_attribute( 'data-snn-in' ) . ' ' . $id ) );
		}
		return $tags->get_updated_html();
	}

	/** In the editor's preview: a click selects the text in the editor, and the editor can point at an element. */
	public static function preview_script() {
		?>
<style>[data-snn-on]{outline:2px solid #3858e9 !important;outline-offset:3px}</style>
<script>
( function () {
	document.addEventListener( 'click', function ( e ) {
		e.preventDefault();
		// From the clicked element outwards: the editor takes the first one it knows.
		// The texts of the innermost elements tell apart the several texts of one component, and find those without an ID.
		var ids = [], texts = [];
		for ( var el = e.target; el && el !== document.body; el = el.parentElement ) {
			ids = ids.concat( el.id || [], ( el.dataset && el.dataset.snnIn || '' ).split( ' ' ).filter( Boolean ) );
			if ( texts.length < 5 && el.textContent.length < 5000 ) {
				texts.push( el.textContent.replace( /\s+/g, ' ' ).trim() );
			}
		}
		window.parent.postMessage( { snnTr: ids, texts: texts }, location.origin );
	}, true );
	window.addEventListener( 'message', function ( e ) {
		if ( e.origin !== location.origin || ! e.data || typeof e.data.snnTrShow !== 'string' ) {
			return;
		}
		document.querySelectorAll( '[data-snn-on]' ).forEach( function ( n ) {
			n.removeAttribute( 'data-snn-on' );
		} );
		var el = document.getElementById( e.data.snnTrShow );
		if ( el && e.data.text ) {
			// The second copy of a component has -2 behind its IDs: the copy that shows the text.
			el = Array.from( document.querySelectorAll( '[id^="' + CSS.escape( e.data.snnTrShow ) + '-"]' ) ).concat( el ).filter( function ( n ) {
				return /^(-\d+)?$/.test( n.id.slice( e.data.snnTrShow.length ) ) && n.textContent.replace( /\s+/g, ' ' ).trim() === e.data.text;
			} ).pop() || el;
		}
		if ( ! el || e.data.text ) {
			// A text of a component, or of a block without an ID: the innermost element that shows it.
			var inside = '[data-snn-in~="' + CSS.escape( e.data.snnTrShow ) + '"]';
			el = el || Array.from( document.querySelectorAll( e.data.snnTrShow ? inside : 'body *' ) ).filter( function ( n ) {
				return n.textContent.replace( /\s+/g, ' ' ).trim() === e.data.text;
			} ).pop() || ( e.data.snnTrShow ? document.querySelector( inside ) : null );
		}
		if ( el ) {
			el.setAttribute( 'data-snn-on', '' );
			el.scrollIntoView( { block: 'center', behavior: 'smooth' } );
		}
	} );
} )();
</script>
		<?php
	}
}

<?php
/**
 * Prints the page's SEO: the title, the tags in the head and the structured data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Head {

	public static function init() {
		add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 100 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
		add_filter( 'get_canonical_url', array( __CLASS__, 'canonical' ), 10, 2 );
		add_action( 'wp_head', array( __CLASS__, 'tags' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'schema' ), 20 );
		add_filter( 'oembed_response_data', array( __CLASS__, 'embed_author' ) );
		// WooCommerce: its website and breadcrumb data would repeat ours.
		add_filter( 'woocommerce_structured_data_website', array( __CLASS__, 'drop' ) );
		add_filter( 'woocommerce_structured_data_breadcrumblist', array( __CLASS__, 'drop' ) );
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'seller' ), 20 );
		add_filter( 'woocommerce_structured_data_online_store', array( __CLASS__, 'store' ), 20 );
		add_filter( 'snn_tr_alternates_of', array( __CLASS__, 'alternates_of' ) );
		add_filter( 'render_block_data', array( __CLASS__, 'count_sections' ), 10, 3 );
		add_filter( 'render_block_snn/image', array( __CLASS__, 'first_image' ) );
	}

	public static function drop( $data ) {
		return SNN_SEO::on() ? array() : $data;
	}

	/** The shop is the business of the settings, so its products and the return policy point to it. */
	public static function seller( $data ) {
		if ( SNN_SEO::on() && is_array( $data ) && ! empty( $data['offers'] ) && is_array( $data['offers'] ) ) {
			foreach ( $data['offers'] as $i => $offer ) {
				if ( is_array( $offer ) && isset( $offer['seller'] ) ) {
					$data['offers'][ $i ]['seller'] = array( '@id' => home_url( '/#publisher' ) );
				}
			}
		}
		return $data;
	}

	public static function store( $data ) {
		return SNN_SEO::on() && is_array( $data ) && 'person' !== SNN_SEO_Settings::get( 'business' )['kind'] ? array( '@id' => home_url( '/#publisher' ) ) + $data : $data;
	}

	/** Language links of a list lead to its clean address, like its canonical: no sorting, no filter. */
	public static function alternates_of( $url ) {
		$p = SNN_SEO::on() && ! is_singular() ? SNN_SEO_Page::current() : null;
		return $p && '' !== $p['url'] ? $p['url'] : $url;
	}

	/** The document title is printed as it is, so it is escaped here. */
	public static function title( $title ) {
		if ( ! SNN_SEO::on() || is_admin() || is_feed() ) {
			return $title;
		}
		$own = SNN_SEO_Page::current()['title'];
		return '' !== $own ? esc_html( $own ) : $title;
	}

	public static function robots( $robots ) {
		if ( ! SNN_SEO::on() || is_admin() || ! did_action( 'wp' ) || is_embed() ) {
			return $robots;
		}
		$p = SNN_SEO_Page::current();
		if ( $p['noindex'] ) {
			unset( $robots['index'], $robots['max-image-preview'] );
			$robots['noindex'] = true;
		}
		if ( $p['nofollow'] ) {
			unset( $robots['follow'] );
			$robots['nofollow'] = true;
		} elseif ( $p['noindex'] && empty( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}
		return $robots;
	}

	/** Core prints the canonical of single pages; an own one takes its place. */
	public static function canonical( $url, $post ) {
		if ( ! SNN_SEO::on() || ! is_singular() ) {
			return $url;
		}
		$p = SNN_SEO_Page::current();
		return $p['object'] && $p['object']->ID === $post->ID && '' !== $p['canonical'] ? $p['canonical'] : $url;
	}

	private static function meta( $name, $value, $attribute = 'property' ) {
		if ( '' !== (string) $value ) {
			printf( '<meta %s="%s" content="%s">' . "\n", $attribute, esc_attr( $name ), esc_attr( $value ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	public static function tags() {
		if ( ! SNN_SEO::on() ) {
			return;
		}
		$p = SNN_SEO_Page::current();
		$s = SNN_SEO_Settings::all();
		if ( is_front_page() ) {
			foreach ( array( 'google' => 'google-site-verification', 'bing' => 'msvalidate.01', 'pinterest' => 'p:domain_verify', 'yandex' => 'yandex-verification' ) as $key => $name ) {
				self::meta( $name, $s['verify'][ $key ], 'name' );
			}
		}
		if ( in_array( $p['kind'], array( '', '404', 'search' ), true ) ) {
			return;
		}
		foreach ( SNN_SEO_Crawlers::bing() as $rule ) {
			self::meta( 'Bingbot', $rule, 'name' );
		}
		$url = SNN_SEO_Page::address( $p );
		self::meta( 'description', $p['description'], 'name' );
		if ( ! is_singular() && '' !== $url ) {
			// Marked as an address of its language already: SNN Translate leaves it alone.
			printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $url ) );
		}

		$post  = 'post' === $p['kind'] ? $p['object'] : null;
		$own   = function ( $name ) use ( $p ) {
			$value = $p['object'] instanceof WP_Post || $p['object'] instanceof WP_Term ? (string) SNN_SEO_Page::field( $p['object'], $name ) : '';
			return '' === $value ? '' : SNN_SEO_Tags::render( $value, $p['object'] instanceof WP_Post ? array( 'post' => $p['object'] ) : array( 'term' => $p['object'] ) );
		};
		$title = $own( 'social_title' );
		$desc  = $own( 'social_description' );
		$image = SNN_SEO_Page::image( $p );
		$article = $post && in_array( $p['type'], array( 'Article', 'BlogPosting', 'NewsArticle' ), true );
		self::meta( 'og:type', $article ? 'article' : ( 'author' === $p['kind'] ? 'profile' : 'website' ) );
		self::meta( 'og:site_name', get_bloginfo( 'name' ) );
		// de_DE_formal is a WordPress name; networks know de_DE.
		self::meta( 'og:locale', preg_replace( '/^([a-z]{2,3}_[A-Z]{2})_.+$/', '$1', get_locale() ) );
		self::meta( 'og:url', $url );
		self::meta( 'og:title', '' !== $title ? $title : $p['title'] );
		self::meta( 'og:description', '' !== $desc ? $desc : $p['description'] );
		if ( $article ) {
			self::meta( 'article:published_time', get_post_time( 'c', true, $post ) );
			self::meta( 'article:modified_time', get_post_modified_time( 'c', true, $post ) );
		}
		if ( $image ) {
			self::meta( 'og:image', $image['url'] );
			self::meta( 'og:image:width', $image['width'] );
			self::meta( 'og:image:height', $image['height'] );
			self::meta( 'og:image:alt', $image['alt'] );
		}
		// X reads the og: tags for everything else.
		self::meta( 'twitter:card', $image ? 'summary_large_image' : 'summary', 'name' );
		self::meta( 'twitter:site', '' !== $s['twitter'] ? '@' . $s['twitter'] : '', 'name' );
	}

	public static function schema() {
		if ( ! SNN_SEO::on() ) {
			return;
		}
		$graph = SNN_SEO_Schema::graph( SNN_SEO_Page::current() );
		if ( $graph ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => array_values( $graph ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/** Embeds in Discord, Slack and Telegram: the site's name in place of the author's. */
	public static function embed_author( $data ) {
		if ( SNN_SEO_Settings::get( 'hide_author' ) ) {
			$data['author_name'] = get_bloginfo( 'name' );
			$data['author_url']  = home_url();
		}
		return $data;
	}

	/* The first large picture of the first section is what a visitor waits for: it loads at once. */

	private static $sections = 0;
	private static $done     = false;

	public static function count_sections( $block, $source = array(), $parent = null ) {
		if ( null === $parent && 0 === strpos( (string) $block['blockName'], 'snn/' ) && in_the_loop() && is_main_query() ) {
			++self::$sections;
		}
		return $block;
	}

	public static function first_image( $html ) {
		if ( self::$done || 1 !== self::$sections || is_admin() || ! is_singular() || ! SNN_SEO::on() || wp_is_serving_rest_request() ) {
			return $html;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( 'img' ) ) {
			$width = (int) $tags->get_attribute( 'width' );
			if ( $width < 300 ) { // Small, or of unknown size.
				continue;
			}
			$tags->set_attribute( 'loading', 'eager' );
			$tags->set_attribute( 'fetchpriority', 'high' );
			self::$done = true;
			return $tags->get_updated_html();
		}
		return $html;
	}
}

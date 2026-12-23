<?php
/**
 * What search engines are told about one page. current() reads the request; of_post() and of_term() answer for the
 * editor, the lists and the checks. Everything that prints SEO reads from here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Page {

	/** Fields of one post or term: name => REST type. Stored as _snn_seo_<name>. */
	const FIELDS = array(
		'title'              => 'string',
		'description'        => 'string',
		'noindex'            => 'boolean',
		'nofollow'           => 'boolean',
		'canonical'          => 'string',
		'social_title'       => 'string',
		'social_description' => 'string',
		'social_image'       => 'integer',
		'type'               => 'string',
		'data'               => 'string',
	);

	/** Page types one can choose for a post. */
	const TYPES = array( 'WebPage', 'AboutPage', 'ContactPage', 'Service', 'Article', 'BlogPosting', 'NewsArticle' );

	private static $current = null;

	/** The static home page, or 0. */
	public static function front() {
		return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	}

	public static function field( $object, $name ) {
		if ( $object instanceof WP_Term ) {
			return get_term_meta( $object->term_id, '_snn_seo_' . $name, true );
		}
		return $object instanceof WP_Post ? get_post_meta( $object->ID, '_snn_seo_' . $name, true ) : '';
	}

	/** Cart, checkout and account: pages without content for a search engine. */
	public static function private_pages() {
		$out = array();
		foreach ( function_exists( 'wc_get_page_id' ) ? array( 'cart', 'checkout', 'myaccount' ) : array() as $page ) {
			$out[] = (int) wc_get_page_id( $page );
		}
		return array_filter( $out, function ( $id ) {
			return $id > 0;
		} );
	}

	/** Why a post is not shown in search results: '' (it is), 'page', 'type', 'shop', 'password'. */
	public static function hidden( WP_Post $post ) {
		if ( self::field( $post, 'noindex' ) ) {
			return 'page';
		}
		// The shop and the posts page stand for the list of their type: its switch counts.
		$stands = self::stands_for( $post->ID );
		if ( ! SNN_SEO_Settings::type( '' !== $stands ? $stands : $post->post_type )['index'] ) {
			return 'type';
		}
		if ( in_array( $post->ID, self::private_pages(), true ) ) {
			return 'shop';
		}
		return '' !== $post->post_password ? 'password' : '';
	}

	/** The post type whose list this page shows (the shop, the posts page), or ''. */
	public static function stands_for( $id ) {
		if ( function_exists( 'wc_get_page_id' ) && (int) wc_get_page_id( 'shop' ) === (int) $id ) {
			return 'product';
		}
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === (int) $id ? 'post' : '';
	}

	/** An author without posts has nothing to find, only a name. */
	public static function author_hidden( $id ) {
		return ! SNN_SEO_Settings::get( 'author_index' ) || ! count_user_posts( $id, 'post', true );
	}

	public static function term_hidden( WP_Term $term ) {
		return self::field( $term, 'noindex' ) || ! SNN_SEO_Settings::tax( $term->taxonomy )['index'] || ! self::term_used( $term );
	}

	/** A term with posts, or with a child that has some. */
	private static function term_used( WP_Term $term ) {
		if ( $term->count > 0 ) {
			return true;
		}
		$children = is_taxonomy_hierarchical( $term->taxonomy ) ? get_terms( array( 'taxonomy' => $term->taxonomy, 'child_of' => $term->term_id, 'hide_empty' => true, 'fields' => 'ids', 'number' => 1 ) ) : array();
		return is_array( $children ) && $children;
	}

	private static function base() {
		return array(
			'kind'        => '',
			'object'      => null,
			'title'       => '',
			'description' => '',
			'url'         => '',
			'canonical'   => '',
			'noindex'     => false,
			'nofollow'    => false,
			'type'        => 'WebPage',
			'image'       => 0,
			'paged'       => 1,
		);
	}

	/** A template with the chosen character between its parts. */
	public static function separated( $template ) {
		$sep = SNN_SEO_Settings::get( 'sep' );
		return '-' === $sep ? $template : str_replace( ' - ', ' ' . $sep . ' ', $template );
	}

	/** Own values first, then the template. */
	private static function texts( array $p, $object, $title, $desc, array $ctx ) {
		$own_title        = (string) self::field( $object, 'title' );
		$own_desc         = (string) self::field( $object, 'description' );
		$p['title']       = SNN_SEO_Tags::render( '' !== $own_title ? $own_title : self::separated( $title ), $ctx );
		$p['description'] = SNN_SEO_Tags::render( '' !== $own_desc ? $own_desc : $desc, $ctx );
		$p['image']       = (int) self::field( $object, 'social_image' );
		$p['nofollow']    = (bool) self::field( $object, 'nofollow' );
		$p['canonical']   = (string) self::field( $object, 'canonical' );
		return $p;
	}

	public static function of_post( WP_Post $post ) {
		$set         = SNN_SEO_Settings::type( $post->post_type );
		$p           = self::texts( self::base(), $post, $set['title'], $set['desc'], array( 'post' => $post ) );
		$type        = (string) self::field( $post, 'type' );
		$p['kind']   = 'post';
		$p['object'] = $post;
		$p['url']    = (string) get_permalink( $post );
		$p['type']   = in_array( $type, self::TYPES, true ) ? $type : $set['schema'];
		if ( self::front() === $post->ID && '' === $type ) {
			$p['type'] = 'WebPage';
		}
		$p['noindex'] = '' !== self::hidden( $post );
		if ( ! $p['image'] ) {
			$p['image'] = (int) get_post_thumbnail_id( $post );
		}
		if ( ! $p['image'] ) {
			$p['image'] = self::content_image( $post );
		}
		return $p;
	}

	/** The first picture of a page that is large enough to be shared, components included. */
	public static function content_image( WP_Post $post ) {
		if ( '' !== $post->post_password ) {
			return 0;
		}
		foreach ( SNN_SEO_Text::pictures( $post ) as $id ) {
			$data = wp_get_attachment_metadata( $id );
			if ( ( $data['width'] ?? 0 ) >= 600 && ( $data['height'] ?? 0 ) >= 300 && in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ), true ) ) {
				return $id;
			}
		}
		return 0;
	}

	public static function of_term( WP_Term $term ) {
		$set          = SNN_SEO_Settings::tax( $term->taxonomy );
		$p            = self::texts( self::base(), $term, $set['title'], $set['desc'], array( 'term' => $term ) );
		$link         = get_term_link( $term );
		$p['kind']    = 'term';
		$p['object']  = $term;
		$p['url']     = is_wp_error( $link ) ? '' : $link;
		$p['type']    = 'CollectionPage';
		$p['noindex'] = self::term_hidden( $term );
		if ( ! $p['image'] && 'product_cat' === $term->taxonomy ) {
			$p['image'] = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
		}
		return $p;
	}

	/** An archive that a page stands for (the shop, the posts page): the page's own SEO values count. */
	private static function of_archive( $post_type, $page, $label, $url ) {
		$set  = SNN_SEO_Settings::type( $post_type );
		$type = get_post_type_object( $post_type );
		$desc = $page ? SNN_SEO_Text::excerpt( $page ) : '';
		// WooCommerce describes the type for the shop's owner, not for visitors.
		$note = $type && 'product' !== $post_type ? $type->description : '';
		$ctx  = array( 'archive' => $page ? get_the_title( $page ) : $label, 'archive_desc' => '' !== $desc ? $desc : SNN_SEO_Text::plain( $note ) );
		$p    = self::texts( self::base(), $page, $set['archive_title'], $set['archive_desc'], $ctx );

		$p['kind']    = 'archive';
		$p['object']  = $page;
		$p['url']     = $url;
		$p['type']    = 'CollectionPage';
		$p['noindex'] = ! $set['index'] || ( $page && self::field( $page, 'noindex' ) );
		return $p;
	}

	public static function reset() {
		self::$current = null;
	}

	/** The page of this request. Call after the main query ran. */
	public static function current() {
		if ( null === self::$current ) {
			self::$current = self::read();
		}
		return self::$current;
	}

	private static function read() {
		$s      = SNN_SEO_Settings::all();
		$object = get_queried_object();
		$p      = self::base();
		if ( is_404() ) {
			$p['kind']    = '404';
			$p['title']   = SNN_SEO_Tags::render( self::separated( $s['notfound_title'] ), array() );
			$p['noindex'] = true;
		} elseif ( is_search() ) {
			$p['kind']    = 'search';
			$p['title']   = SNN_SEO_Tags::render( self::separated( $s['search_title'] ), array( 'search' => get_search_query( false ) ) );
			$p['noindex'] = true;
		} elseif ( is_singular() && $object instanceof WP_Post ) {
			$p = self::of_post( $object );
		} elseif ( is_home() && ! is_front_page() ) {
			$page = get_post( (int) get_option( 'page_for_posts' ) );
			$p    = self::of_archive( 'post', $page, __( 'Blog', 'snn' ), $page ? get_permalink( $page ) : home_url( '/' ) );
		} elseif ( is_front_page() || is_home() ) {
			$p['kind']        = 'home';
			$p['title']       = SNN_SEO_Tags::render( self::separated( $s['home_title'] ), array() );
			$p['description'] = SNN_SEO_Tags::render( $s['home_desc'], array() );
			$p['url']         = home_url( '/' );
		} elseif ( is_post_type_archive() ) {
			$type  = get_query_var( 'post_type' );
			$type  = is_array( $type ) ? (string) reset( $type ) : (string) $type;
			$about = get_post_type_object( $type );
			$page  = 'product' === $type && function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) > 0 ? get_post( wc_get_page_id( 'shop' ) ) : null;
			$p     = self::of_archive( $type, $page, $about ? $about->labels->name : $type, (string) get_post_type_archive_link( $type ) );
		} elseif ( $object instanceof WP_Term ) {
			$p = self::of_term( $object );
		} elseif ( is_author() && $object instanceof WP_User ) {
			$p['kind']        = 'author';
			$p['object']      = $object;
			$p['title']       = SNN_SEO_Tags::render( self::separated( $s['author_title'] ), array( 'author' => $object ) );
			$p['description'] = SNN_SEO_Tags::render( $s['author_desc'], array( 'author' => $object ) );
			$p['url']         = get_author_posts_url( $object->ID );
			$p['type']        = 'ProfilePage';
			$p['noindex']     = self::author_hidden( $object->ID );
		} elseif ( is_date() ) {
			$year  = (int) get_query_var( 'year' );
			$month = (int) get_query_var( 'monthnum' );
			$day   = (int) get_query_var( 'day' );
			$stamp = gmmktime( 12, 0, 0, max( 1, $month ), max( 1, $day ), $year ? $year : (int) gmdate( 'Y' ) );
			$date  = wp_date( $day ? get_option( 'date_format' ) : ( $month ? 'F Y' : 'Y' ), $stamp, new DateTimeZone( 'UTC' ) );

			$p['kind']    = 'date';
			$p['title']   = SNN_SEO_Tags::render( self::separated( $s['date_title'] ), array( 'date' => $date ) );
			$p['url']     = $day ? get_day_link( $year, $month, $day ) : ( $month ? get_month_link( $year, $month ) : get_year_link( $year ) );
			$p['type']    = 'CollectionPage';
			$p['noindex'] = ! $s['date_index'];
		}

		$p['paged'] = max( 1, (int) get_query_var( 'paged' ), is_singular() ? (int) get_query_var( 'page' ) : 1 );
		if ( $p['paged'] > 1 && '' !== $p['title'] ) {
			/* translators: %d: page number */
			$p['title'] .= ' ' . $s['sep'] . ' ' . sprintf( __( 'Page %d', 'snn' ), $p['paged'] );
			if ( '' !== $p['url'] && ! is_singular() ) {
				$p['url'] = self::paged( $p['url'], $p['paged'] );
			}
		}
		if ( '' !== $p['canonical'] ) {
			// A copy of another page: never of itself on page 2.
			$p['canonical'] = $p['paged'] > 1 ? '' : $p['canonical'];
		}
		$p['title']       = (string) apply_filters( 'snn_seo_title', $p['title'], $p );
		$p['description'] = (string) apply_filters( 'snn_seo_description', $p['description'], $p );
		return apply_filters( 'snn_seo_page', $p );
	}

	private static function paged( $url, $page ) {
		global $wp_rewrite;
		if ( ! $wp_rewrite->using_permalinks() || false !== strpos( $url, '?' ) ) {
			return add_query_arg( 'paged', $page, $url );
		}
		return user_trailingslashit( trailingslashit( $url ) . $wp_rewrite->pagination_base . '/' . $page, 'paged' );
	}

	/** The one address of a page: its own canonical, or its url in the language shown. '' for search and 404. */
	public static function address( array $p ) {
		return '' !== $p['canonical'] ? $p['canonical'] : ( '' !== $p['url'] ? SNN_SEO::localize( $p['url'] ) : '' );
	}

	/** The share image: array( url, width, height, alt ), or null. The page's own, a drawn one (share.php), the default. */
	public static function image( array $p ) {
		foreach ( array( $p['image'], 'drawn', (int) SNN_SEO_Settings::get( 'image' ) ) as $id ) {
			if ( 'drawn' === $id ) {
				$drawn = SNN_SEO_Share::image( $p );
				if ( $drawn ) {
					return $drawn;
				}
				continue;
			}
			if ( ! $id ) {
				continue;
			}
			$src = wp_get_attachment_image_src( $id, 'full' );
			// Networks read up to about 5 MB: a very large original is replaced by a smaller size.
			if ( $src && $src[1] > 2400 ) {
				$src = wp_get_attachment_image_src( $id, '2048x2048' ) ?: $src;
			}
			if ( $src ) {
				return array( 'url' => $src[0], 'width' => (int) $src[1], 'height' => (int) $src[2], 'alt' => trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) );
			}
		}
		return null;
	}
}

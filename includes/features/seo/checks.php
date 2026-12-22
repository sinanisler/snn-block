<?php
/**
 * What is wrong with a page, as a short list of real problems. Reads the page as it is rendered (H1, pictures, links)
 * and what search engines are told about it. scan() stores the result per page for the overview.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Checks {

	const META    = '_snn_seo_scan';
	const VERSION = 1;
	const TITLE   = 60;
	const DESC    = 160;

	/** id => array( level, label, why ). 'fix' is a problem, 'hint' an improvement. */
	public static function catalog() {
		return array(
			'h1_none'     => array( 'fix', __( 'No H1 heading', 'snn' ), __( 'The main topic of the page is not clear.', 'snn' ) ),
			'alt'         => array( 'fix', __( 'Images without alt text', 'snn' ), __( 'Screen readers and image search get nothing.', 'snn' ) ),
			'broken'      => array( 'fix', __( 'Links to missing pages', 'snn' ), __( 'Visitors land on "Page not found".', 'snn' ) ),
			'desc_none'   => array( 'fix', __( 'No description', 'snn' ), __( 'There is no text on the page to use, and none was written.', 'snn' ) ),
			'title_same'  => array( 'fix', __( 'Pages with the same title', 'snn' ), __( 'Hard to tell apart in search results.', 'snn' ) ),
			'h1_many'     => array( 'hint', __( 'More than one H1 heading', 'snn' ), __( 'One main heading is clearer.', 'snn' ) ),
			'order'       => array( 'hint', __( 'Heading levels are skipped', 'snn' ), __( 'For example H2 followed by H4.', 'snn' ) ),
			'title_long'  => array( 'hint', __( 'Title is long', 'snn' ), __( 'Search results cut titles at about 60 characters.', 'snn' ) ),
			'desc_long'   => array( 'hint', __( 'Description is long', 'snn' ), __( 'Search results cut descriptions at about 160 characters.', 'snn' ) ),
			'desc_auto'   => array( 'hint', __( 'No own description', 'snn' ), __( 'The first sentences of the page are used.', 'snn' ) ),
			'links_none'  => array( 'hint', __( 'No link to another page of the site', 'snn' ), __( 'Links help visitors and search engines to go on.', 'snn' ) ),
			'little_text' => array( 'hint', __( 'Very little text', 'snn' ), __( 'There is not much a search engine can find.', 'snn' ) ),
		);
	}

	private static function render( WP_Post $post ) {
		return (string) SNN_Dynamic_Data::with_post( $post, function () use ( $post ) {
			$html = do_blocks( $post->post_content );
			return has_blocks( $post->post_content ) ? $html : wpautop( $html );
		} );
	}

	/** Does the template of this post print its title as the H1? */
	private static function template_title( WP_Post $post ) {
		static $cache = array();
		$own   = (string) get_page_template_slug( $post );
		$slugs = array_filter( array_merge( array( $own ), 'page' === $post->post_type ? array( 'page', 'singular', 'index' ) : array( 'single-' . $post->post_type, 'single', 'singular', 'index' ) ) );
		$key   = implode( '|', $slugs );
		if ( ! isset( $cache[ $key ] ) ) {
			$found         = get_block_templates( array( 'slug__in' => $slugs ) );
			$cache[ $key ] = false;
			foreach ( $slugs as $slug ) {
				foreach ( $found as $template ) {
					if ( $template->slug === $slug ) {
						$cache[ $key ] = (bool) preg_match( '/wp:(post-title|woocommerce\/product-title)[^>]*"level":1\b|"tagName":"h1"[^>]*\{(the_title|post_title)|\{(the_title|post_title)[^>]*"tagName":"h1"/', $template->content );
						break 2;
					}
				}
			}
		}
		return $cache[ $key ];
	}

	private static function decorative( array $blocks ) {
		$count = 0;
		foreach ( $blocks as $b ) {
			$count += 'snn/image' === $b['blockName'] && ! empty( $b['attrs']['altDecorative'] ) ? 1 : 0;
			$count += self::decorative( $b['innerBlocks'] ?? array() );
		}
		return $count;
	}

	/**
	 * Checks one post. With $deep, links are followed too. Returns array( issues (id => count), title, description,
	 * words, links ).
	 */
	public static function read( WP_Post $post, $deep = false ) {
		$p      = SNN_SEO_Page::of_post( $post );
		$html   = self::render( $post );
		$issues = array();
		$levels = array();
		$empty  = 0;
		$links  = array();
		$tags   = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$tag = $tags->get_tag();
			if ( preg_match( '/^H([1-6])$/', $tag, $m ) ) {
				$levels[] = (int) $m[1];
			} elseif ( 'IMG' === $tag && '' === trim( (string) $tags->get_attribute( 'alt' ) ) && ! in_array( $tags->get_attribute( 'role' ), array( 'presentation', 'none' ), true ) && 'true' !== $tags->get_attribute( 'aria-hidden' ) ) {
				++$empty;
			} elseif ( 'A' === $tag && is_string( $tags->get_attribute( 'href' ) ) ) {
				$links[] = $tags->get_attribute( 'href' );
			}
		}
		$empty -= self::decorative( parse_blocks( $post->post_content ) );
		$h1     = count( array_keys( $levels, 1, true ) ) + ( self::template_title( $post ) ? 1 : 0 );
		$words  = SNN_SEO_Text::words( SNN_SEO_Text::plain( $html ) );
		$here   = array();
		$home   = untrailingslashit( home_url() );
		foreach ( array_unique( $links ) as $url ) {
			$url = html_entity_decode( $url );
			$url = '/' === ( $url[0] ?? '' ) && '/' !== ( $url[1] ?? '' ) ? set_url_scheme( '//' . wp_parse_url( $home, PHP_URL_HOST ) . $url, wp_parse_url( $home, PHP_URL_SCHEME ) ) : $url;
			if ( $url === $home || 0 === strpos( $url, $home . '/' ) ) {
				$here[] = strtok( $url, '#' );
			}
		}
		$here = array_diff( array_unique( $here ), array( $p['url'] ) );

		if ( 0 === $h1 ) {
			$issues['h1_none'] = 1;
		} elseif ( $h1 > 1 ) {
			$issues['h1_many'] = $h1;
		}
		foreach ( $levels as $i => $level ) {
			if ( $i && $level > $levels[ $i - 1 ] + 1 ) {
				$issues['order'] = ( $issues['order'] ?? 0 ) + 1;
			}
		}
		if ( $empty > 0 ) {
			$issues['alt'] = $empty;
		}
		if ( mb_strlen( $p['title'] ) > self::TITLE ) {
			$issues['title_long'] = 1;
		}
		if ( '' === $p['description'] ) {
			$issues['desc_none'] = 1;
		} elseif ( '' === (string) SNN_SEO_Page::field( $post, 'description' ) ) {
			$issues['desc_auto'] = 1;
		} elseif ( mb_strlen( $p['description'] ) > self::DESC ) {
			$issues['desc_long'] = 1;
		}
		if ( ! $here ) {
			$issues['links_none'] = 1;
		}
		if ( $words < 50 ) {
			$issues['little_text'] = 1;
		}
		if ( in_array( $post->ID, SNN_SEO_Sitemap::stand_ins(), true ) ) {
			// The shop or the posts page: visitors see a list there, not this page's content.
			$issues = array_diff_key( $issues, array_flip( array( 'h1_none', 'h1_many', 'order', 'alt', 'links_none', 'little_text' ) ) );
		}
		$broken = $deep ? self::broken( $here ) : array();
		if ( $broken ) {
			$issues['broken'] = count( $broken );
		}
		return array( 'issues' => $issues, 'title' => $p['title'], 'description' => $p['description'], 'words' => $words, 'broken' => $broken );
	}

	/** Addresses of this site that answer "not found". Known pages are not asked for; others at most 8 at a time. */
	private static function broken( array $urls ) {
		$out   = array();
		$asked = 0;
		foreach ( $urls as $url ) {
			$path = strtok( $url, '?' );
			if ( preg_match( '#/wp-(admin|login|json)|\.(?!html?$)[a-z0-9]{2,5}$|add-to-cart#i', $url ) || url_to_postid( $path ) || untrailingslashit( $path ) === untrailingslashit( home_url() ) ) {
				continue;
			}
			$key   = 'snn_seo_link_' . md5( $path );
			$state = get_transient( $key );
			if ( false === $state && $asked < 8 ) {
				++$asked;
				$answer = wp_remote_head( $path, array( 'timeout' => 5, 'redirection' => 3, 'sslverify' => false, 'user-agent' => 'SNN SEO check' ) );
				$code   = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
				$state  = in_array( $code, array( 404, 410 ), true ) ? 'gone' : 'ok';
				set_transient( $key, $state, $code ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
			}
			if ( 'gone' === $state ) {
				$out[] = $path;
			}
		}
		return $out;
	}

	/** The checks of one post for people: list of array( id, level, label, why, count ), what is fine included. */
	public static function report( WP_Post $post, $deep = false ) {
		$read    = self::read( $post, $deep );
		$catalog = self::catalog();
		$list    = array();
		foreach ( $catalog as $id => $c ) {
			if ( isset( $read['issues'][ $id ] ) ) {
				$list[] = array( 'id' => $id, 'level' => $c[0], 'label' => $c[1], 'why' => $c[2], 'count' => $read['issues'][ $id ] );
			}
		}
		$good = array(
			'h1'    => array( ! isset( $read['issues']['h1_none'] ) && ! isset( $read['issues']['h1_many'] ), __( 'One H1 heading', 'snn' ) ),
			'title' => array( ! isset( $read['issues']['title_long'] ), __( 'The title fits', 'snn' ) ),
			'alt'   => array( ! isset( $read['issues']['alt'] ), __( 'Images have an alt text or are marked as decoration', 'snn' ) ),
			'links' => array( ! isset( $read['issues']['links_none'] ), __( 'Links to other pages of the site', 'snn' ) ),
		);
		foreach ( $good as $id => $g ) {
			if ( $g[0] ) {
				$list[] = array( 'id' => 'ok_' . $id, 'level' => 'ok', 'label' => $g[1], 'why' => '', 'count' => 0 );
			}
		}
		$hidden = SNN_SEO_Page::hidden( $post );
		$why    = array(
			'page'     => __( 'Hidden from search engines on this page', 'snn' ),
			'type'     => __( 'Hidden: this content type is hidden in the SEO settings', 'snn' ),
			'shop'     => __( 'Hidden: cart, checkout and account are never shown', 'snn' ),
			'password' => __( 'Hidden: the page has a password', 'snn' ),
		);
		$list[] = '' === $hidden
			? array( 'id' => 'ok_index', 'level' => 'ok', 'label' => __( 'Can be found by search engines', 'snn' ), 'why' => '', 'count' => 0 )
			: array( 'id' => 'hidden', 'level' => 'info', 'label' => $why[ $hidden ], 'why' => '', 'count' => 0 );
		return array( 'checks' => $list, 'broken' => $read['broken'], 'words' => $read['words'] );
	}

	/* The whole site */

	private static function fingerprint( WP_Post $post ) {
		return self::VERSION . '|' . $post->post_modified_gmt . '|' . md5( wp_json_encode( array( SNN_SEO_Settings::type( $post->post_type ), get_post_meta( $post->ID, '_snn_seo_title', true ), get_post_meta( $post->ID, '_snn_seo_description', true ), get_the_title( $post ), get_bloginfo( 'name' ) ) ) );
	}

	public static function scan( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, SNN_SEO_Settings::post_types(), true ) ) {
			return;
		}
		$read = self::read( $post, true );
		update_post_meta( $post->ID, self::META, wp_slash( array( 'mark' => self::fingerprint( $post ), 'issues' => $read['issues'], 'title' => $read['title'], 'broken' => array_slice( $read['broken'], 0, 20 ), 'time' => time() ) ) );
	}

	/** The overview: numbers, the problems with their pages, and the ids that need a new scan. */
	public static function overview() {
		$ids    = get_posts( array( 'post_type' => SNN_SEO_Settings::post_types(), 'post_status' => 'publish', 'posts_per_page' => 3000, 'orderby' => 'modified', 'fields' => 'ids', 'has_password' => false ) );
		$groups = array();
		$stale  = array();
		$titles = array();
		$total  = 0;
		$hidden = 0;
		$last   = 0;
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			_prime_post_caches( $chunk, false, true );
			foreach ( $chunk as $id ) {
				$post = get_post( $id );
				++$total;
				if ( '' !== SNN_SEO_Page::hidden( $post ) ) {
					++$hidden;
					continue;
				}
				$scan = get_post_meta( $id, self::META, true );
				if ( ! is_array( $scan ) || self::fingerprint( $post ) !== ( $scan['mark'] ?? '' ) ) {
					$stale[] = $id;
				}
				if ( ! is_array( $scan ) ) {
					continue;
				}
				$last = max( $last, (int) $scan['time'] );
				$page = array( 'id' => $id, 'title' => SNN_SEO_Text::plain( get_the_title( $post ) ), 'type' => get_post_type_object( $post->post_type )->labels->singular_name, 'edit' => (string) get_edit_post_link( $id, 'raw' ), 'view' => get_permalink( $post ) );
				$titles[ mb_strtolower( $scan['title'] ) ][] = $page;
				foreach ( $scan['issues'] as $issue => $count ) {
					$groups[ $issue ][] = $page + array( 'count' => $count, 'detail' => 'broken' === $issue ? implode( ', ', array_map( function ( $url ) {
						return rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
					}, $scan['broken'] ) ) : '' );
				}
			}
		}
		foreach ( $titles as $title => $pages ) {
			if ( count( $pages ) > 1 && '' !== $title ) {
				foreach ( $pages as $page ) {
					$groups['title_same'][] = $page + array( 'count' => count( $pages ), 'detail' => $title );
				}
			}
		}
		$list = array();
		foreach ( self::catalog() as $id => $c ) {
			if ( ! empty( $groups[ $id ] ) ) {
				$list[] = array( 'id' => $id, 'level' => $c[0], 'label' => $c[1], 'why' => $c[2], 'total' => count( $groups[ $id ] ), 'pages' => array_slice( $groups[ $id ], 0, 100 ) );
			}
		}
		return array( 'total' => $total, 'hidden' => $hidden, 'groups' => $list, 'stale' => $stale, 'last' => $last, 'setup' => self::setup() );
	}

	/** What is still open in the settings: list of array( level, text, tab or link ). */
	private static function setup() {
		$s   = SNN_SEO_Settings::all();
		$out = array();
		if ( ! get_option( 'blog_public' ) ) {
			$out[] = array( 'level' => 'fix', 'text' => __( 'WordPress asks search engines to stay away from the whole website.', 'snn' ), 'link' => admin_url( 'options-reading.php' ), 'action' => __( 'Reading settings', 'snn' ) );
		}
		if ( ! get_option( 'permalink_structure' ) ) {
			$out[] = array( 'level' => 'fix', 'text' => __( 'Page addresses are numbers. The sitemap needs readable addresses.', 'snn' ), 'link' => admin_url( 'options-permalink.php' ), 'action' => __( 'Permalinks', 'snn' ) );
		}
		if ( '' === $s['business']['name'] ) {
			$out[] = array( 'level' => 'hint', 'text' => __( 'Tell search engines who the website belongs to.', 'snn' ), 'tab' => 'business', 'action' => __( 'Business', 'snn' ) );
		}
		if ( ! $s['image'] ) {
			$out[] = array( 'level' => 'hint', 'text' => __( 'Choose a picture for shared pages that have none.', 'snn' ), 'tab' => 'texts', 'action' => __( 'Share picture', 'snn' ) );
		}
		return $out;
	}
}

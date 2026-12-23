<?php
/**
 * What is wrong with a page, as a short list of real problems. Reads the page as it is rendered (H1, pictures, links)
 * and what search engines are told about it. scan() stores the result per page for the overview. A result is due again when
 * the page, a page it links to, a component on it or a template changes, and after a week (init()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Checks {

	const META    = '_snn_seo_scan';
	const USES    = '_snn_seo_uses';  // What the page depends on: ,p12, a page it links to, ,c5, a component, ,b, a dead link.
	const FINAL   = '_snn_seo_final'; // Its title in lower case, to find the same one elsewhere.
	const VERSION = 2;
	const WIDTH   = 580; // Pixels a title may have in Google's results on a computer.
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
			'lang'        => array( 'fix', __( 'Problems in a translation', 'snn' ), __( 'The page of another language has one of the problems above.', 'snn' ) ),
			'order'       => array( 'hint', __( 'Heading levels are skipped', 'snn' ), __( 'For example H2 followed by H4.', 'snn' ) ),
			'title_long'  => array( 'hint', __( 'Title is long', 'snn' ), __( 'Search results cut titles after about 580 pixels, 50 to 60 letters.', 'snn' ) ),
			'desc_long'   => array( 'hint', __( 'Description is long', 'snn' ), __( 'Search results cut descriptions at about 160 characters.', 'snn' ) ),
			'desc_auto'   => array( 'hint', __( 'No own description', 'snn' ), __( 'The first sentences of the page are used.', 'snn' ) ),
			'links_none'  => array( 'hint', __( 'No link to another page of the site', 'snn' ), __( 'Links help visitors and search engines to go on.', 'snn' ) ),
			'orphan'      => array( 'hint', __( 'No other page links here in its text', 'snn' ), __( 'Menus are not counted. A link from a matching page helps.', 'snn' ) ),
			'term_desc'   => array( 'hint', __( 'Categories and tags without a description', 'snn' ), __( 'Search engines choose the text themselves.', 'snn' ) ),
			'little_text' => array( 'hint', __( 'Very little text', 'snn' ), __( 'There is not much a search engine can find.', 'snn' ) ),
		);
	}

	/** Library pictures without an alt text on the page read last. */
	private static $bare = array();

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'status' ), 20, 3 );
		add_action( 'post_updated', array( __CLASS__, 'moved' ), 20, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'deleted' ), 20 );
		add_action( 'save_post', array( __CLASS__, 'saved' ), 30, 2 );
		add_action( 'snn_seo_daily', array( __CLASS__, 'daily' ) );
		add_action( 'snn_seo_check', array( __CLASS__, 'work' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		add_action( 'switch_theme', function () {
			wp_clear_scheduled_hook( 'snn_seo_daily' );
			wp_clear_scheduled_hook( 'snn_seo_check' );
		} );
	}

	/* When a stored result is due again */

	public static function schedule() {
		$next = wp_next_scheduled( 'snn_seo_daily' );
		if ( SNN_SEO::on() && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'snn_seo_daily' );
		} elseif ( $next && ! SNN_SEO::on() ) {
			wp_clear_scheduled_hook( 'snn_seo_daily' );
		}
	}

	private static function soon( $seconds = 30 ) {
		if ( SNN_SEO::on() && ! wp_next_scheduled( 'snn_seo_check' ) ) {
			wp_schedule_single_event( time() + $seconds, 'snn_seo_check' );
		}
	}

	/** The pages that depend on something are checked again. */
	private static function due( $token ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s", self::USES, '%,' . $wpdb->esc_like( $token ) . ',%' ) );
		foreach ( $ids as $id ) {
			$scan = get_post_meta( $id, self::META, true );
			if ( is_array( $scan ) && '' !== $scan['mark'] ) {
				$scan['mark'] = '';
				update_post_meta( $id, self::META, wp_slash( $scan ) );
			}
		}
		if ( $ids ) {
			self::soon();
		}
	}

	public static function status( $new, $old, $post ) {
		if ( $new === $old || ( 'publish' !== $new && 'publish' !== $old ) ) {
			return;
		}
		if ( 'publish' === $new ) {
			self::due( 'b' ); // A dead link may lead somewhere now.
		} else {
			self::due( 'p' . $post->ID );
		}
	}

	public static function moved( $id, $after, $before ) {
		if ( 'publish' === $after->post_status && ( $after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent ) ) {
			self::due( 'p' . $id );
		}
	}

	public static function deleted( $id ) {
		self::due( 'p' . $id );
	}

	public static function saved( $id, $post ) {
		if ( 'snn_component' === $post->post_type ) {
			self::due( 'c' . $id );
		} elseif ( in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) ) {
			update_option( 'snn_seo_templates_v', (string) time(), true );
			self::soon( 120 );
		} elseif ( 'publish' === $post->post_status && in_array( $post->post_type, SNN_SEO_Settings::post_types(), true ) ) {
			self::soon();
		}
	}

	/** Once a day: results older than a week are due, the rest is left. */
	public static function daily() {
		if ( SNN_SEO::on() ) {
			self::work( true );
		}
	}

	/** Checks what is due, 20 seconds at a time. */
	public static function work( $old = false ) {
		if ( ! SNN_SEO::on() || get_transient( 'snn_seo_working' ) ) {
			return;
		}
		set_transient( 'snn_seo_working', 1, 2 * MINUTE_IN_SECONDS );
		$end = microtime( true ) + 20;
		$ids = self::overview( true === $old ? WEEK_IN_SECONDS : 0 )['stale'];
		while ( $ids && microtime( true ) < $end ) {
			self::scan( array_shift( $ids ) );
		}
		delete_transient( 'snn_seo_working' );
		if ( $ids ) {
			self::soon( 60 );
		}
	}

	/* One page */

	private static function render( WP_Post $post ) {
		self::$bare = array();
		// alt="" says nothing about why it is empty; the block does. Components and loops pass here too.
		$mark = function ( $html, $block ) {
			$attrs = $block['attrs'] ?? array();
			if ( ! empty( $attrs['altDecorative'] ) ) {
				return str_replace( '<img ', '<img data-snn-decor ', $html );
			}
			if ( ! empty( $attrs['imageId'] ) && preg_match( '/<img [^>]*alt=""/', $html ) ) {
				self::$bare[] = (int) $attrs['imageId'];
			}
			return $html;
		};
		add_filter( 'render_block_snn/image', $mark, 99, 2 );
		$html = (string) SNN_Dynamic_Data::with_post( $post, function () use ( $post ) {
			$html = do_blocks( $post->post_content );
			return has_blocks( $post->post_content ) ? $html : wpautop( $html );
		} );
		remove_filter( 'render_block_snn/image', $mark, 99 );
		return $html;
	}

	/** The width of a title in Google's results (Arial, 20 px), about. The same table is in assets/shared.js. */
	public static function width( $text ) {
		$sum = 0;
		foreach ( mb_str_split( (string) $text ) as $c ) {
			$sum += preg_match( '/[iljI.,:;|!\'’\x{2018}]/u', $c ) ? 5 : ( preg_match( '/[ftr()\[\]\- ]/u', $c ) ? 6.4 : ( preg_match( '/[mwMW@%–—…&]/u', $c ) ? 16.5 : ( preg_match( '/[\x{3000}-\x{9FFF}\x{AC00}-\x{D7AF}]/u', $c ) ? 20 : ( preg_match( '/\p{Lu}/u', $c ) ? 13.8 : 10.8 ) ) ) );
		}
		return (int) round( $sum );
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

	/**
	 * Checks one post. With $deep, links are followed too. Returns array( issues (id => count), title, description,
	 * words, broken, to (IDs it links to), bare (pictures without alt text), lang ).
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
			} elseif ( 'IMG' === $tag && '' === trim( (string) $tags->get_attribute( 'alt' ) ) && null === $tags->get_attribute( 'data-snn-decor' ) && ! in_array( $tags->get_attribute( 'role' ), array( 'presentation', 'none' ), true ) && 'true' !== $tags->get_attribute( 'aria-hidden' ) ) {
				++$empty;
			} elseif ( 'A' === $tag && is_string( $tags->get_attribute( 'href' ) ) ) {
				$links[] = $tags->get_attribute( 'href' );
			}
		}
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
		if ( self::width( $p['title'] ) > self::WIDTH ) {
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
		$to     = array();
		$broken = $deep ? self::broken( $here, $to ) : array();
		$lang   = $deep ? self::translations( $post ) : array();
		if ( $lang ) {
			$issues['lang'] = count( $lang );
		}
		if ( $broken ) {
			$issues['broken'] = count( $broken );
		}
		return array( 'issues' => $issues, 'title' => $p['title'], 'description' => $p['description'], 'words' => $words, 'broken' => $broken, 'to' => $to, 'bare' => array_values( array_unique( self::$bare ) ), 'lang' => $lang );
	}

	/** The published translations of a page, read like a visitor: list of what is wrong, "DE: Title is long". */
	private static function translations( WP_Post $post ) {
		$out = array();
		foreach ( class_exists( 'SNN_TR_Languages' ) ? array_keys( SNN_TR_Languages::targets() ) : array() as $code ) {
			if ( ! SNN_TR_Store::is_live( $post->ID, $code ) ) {
				continue;
			}
			$answer = wp_remote_get( SNN_TR_Front::url( get_permalink( $post ), $code ), array( 'timeout' => 8, 'redirection' => 0, 'sslverify' => false, 'user-agent' => 'SNN SEO check', 'limit_response_size' => 2 * MB_IN_BYTES ) );
			if ( is_wp_error( $answer ) || 200 !== (int) wp_remote_retrieve_response_code( $answer ) ) {
				continue;
			}
			$html  = wp_remote_retrieve_body( $answer );
			$title = preg_match( '#<title>(.*?)</title>#s', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
			$desc  = preg_match( '#<meta name="description" content="([^"]*)"#', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
			$c     = self::catalog();
			if ( self::width( $title ) > self::WIDTH ) {
				$out[] = strtoupper( $code ) . ': ' . $c['title_long'][1];
			}
			if ( '' === $desc ) {
				$out[] = strtoupper( $code ) . ': ' . $c['desc_none'][1];
			} elseif ( mb_strlen( $desc ) > self::DESC ) {
				$out[] = strtoupper( $code ) . ': ' . $c['desc_long'][1];
			}
		}
		return $out;
	}


	/** Addresses of this site that answer "not found". Known pages are not asked for; others at most 8 at a time. */
	private static function broken( array $urls, array &$to ) {
		$out   = array();
		$asked = 0;
		foreach ( $urls as $url ) {
			$path = strtok( $url, '?' );
			if ( preg_match( '#/wp-(admin|login|json)|\.(?!html?$)[a-z0-9]{2,5}$|add-to-cart#i', $url ) || untrailingslashit( $path ) === untrailingslashit( home_url() ) ) {
				continue;
			}
			$id = url_to_postid( $path );
			if ( $id ) {
				$to[] = $id;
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
		if ( $deep ) {
			global $wpdb;
			$same = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = %s AND m.meta_value = %s AND m.post_id <> %d", self::FINAL, mb_strtolower( $read['title'] ), $post->ID ) );
			if ( $same ) {
				array_unshift( $list, array( 'id' => 'title_same', 'level' => 'fix', 'label' => __( 'Another page has the same title', 'snn' ), 'why' => $catalog['title_same'][2], 'count' => $same ) );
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
		if ( '' === $hidden && ! get_option( 'blog_public' ) ) {
			$hidden        = 'site';
			$why['site'] = __( 'Hidden: WordPress asks search engines to stay away from the whole website (Settings, Reading)', 'snn' );
		}
		$list[] = '' === $hidden
			? array( 'id' => 'ok_index', 'level' => 'ok', 'label' => __( 'Can be found by search engines', 'snn' ), 'why' => '', 'count' => 0 )
			: array( 'id' => 'hidden', 'level' => 'info', 'label' => $why[ $hidden ], 'why' => '', 'count' => 0 );
		return array( 'checks' => $list, 'broken' => $read['broken'], 'lang' => $read['lang'], 'words' => $read['words'] );
	}

	/* The whole site */

	private static function fingerprint( WP_Post $post ) {
		return self::VERSION . '|' . $post->post_modified_gmt . '|' . md5( wp_json_encode( array( SNN_SEO_Settings::type( $post->post_type ), get_post_meta( $post->ID, '_snn_seo_title', true ), get_post_meta( $post->ID, '_snn_seo_description', true ), get_the_title( $post ), get_bloginfo( 'name' ), get_option( 'snn_seo_templates_v', '' ) ) ) );
	}

	/** The stored result of a post, or null; $scan['current'] says whether it still fits the page. */
	public static function stored( WP_Post $post ) {
		$scan = get_post_meta( $post->ID, self::META, true );
		return is_array( $scan ) ? array( 'current' => self::fingerprint( $post ) === ( $scan['mark'] ?? '' ) ) + $scan : null;
	}

	public static function scan( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, SNN_SEO_Settings::post_types(), true ) ) {
			return;
		}
		$read = self::read( $post, true );
		update_post_meta( $post->ID, self::META, wp_slash( array( 'mark' => self::fingerprint( $post ), 'issues' => $read['issues'], 'title' => $read['title'], 'broken' => array_slice( $read['broken'], 0, 20 ), 'lang' => $read['lang'], 'bare' => array_slice( $read['bare'], 0, 50 ), 'to' => array_slice( array_values( array_unique( $read['to'] ) ), 0, 300 ), 'time' => time() ) ) );
		$uses = array_merge( array_map( function ( $i ) {
			return 'p' . $i;
		}, array_unique( $read['to'] ) ), array_map( function ( $i ) {
			return 'c' . $i;
		}, SNN_SEO_Text::components( $post->post_content ) ), $read['broken'] ? array( 'b' ) : array() );
		update_post_meta( $post->ID, self::USES, ',' . implode( ',', $uses ) . ',' );
		update_post_meta( $post->ID, self::FINAL, wp_slash( mb_strtolower( $read['title'] ) ) );
	}

	const MOST = 3000;

	/** The overview: numbers, the problems with their pages, and the ids that need a new scan ($age: older ones too). */
	public static function overview( $age = 0 ) {
		$ids    = get_posts( array( 'post_type' => SNN_SEO_Settings::post_types(), 'post_status' => 'publish', 'posts_per_page' => self::MOST, 'orderby' => 'modified', 'fields' => 'ids', 'has_password' => false ) );
		$groups = array();
		$stale  = array();
		$titles = array();
		$total  = 0;
		$hidden = 0;
		$last   = 0;
		$linked = array();
		$seen   = array();
		$troubled = array();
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
				if ( ! is_array( $scan ) || self::fingerprint( $post ) !== ( $scan['mark'] ?? '' ) || ( $age && (int) $scan['time'] < time() - $age ) ) {
					$stale[] = $id;
				}
				if ( ! is_array( $scan ) ) {
					continue;
				}
				$last = max( $last, (int) $scan['time'] );
				$page = array( 'id' => $id, 'title' => SNN_SEO_Text::plain( get_the_title( $post ) ), 'type' => get_post_type_object( $post->post_type )->labels->singular_name, 'edit' => (string) get_edit_post_link( $id, 'raw' ), 'view' => get_permalink( $post ) );
				$titles[ mb_strtolower( $scan['title'] ) ][] = $page;
				$linked += array_fill_keys( (array) ( $scan['to'] ?? array() ), true );
				$seen[ $id ] = $page;
				foreach ( $scan['issues'] as $issue => $count ) {
					$groups[ $issue ][] = $page + array( 'count' => $count, 'detail' => 'broken' === $issue ? implode( ', ', array_map( function ( $url ) {
						return rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
					}, $scan['broken'] ) ) : ( 'lang' === $issue ? implode( ', ', $scan['lang'] ?? array() ) : '' ) );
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
		// Pages without a link from another text: only once every page was read.
		if ( ! $stale && count( $seen ) > 1 ) {
			foreach ( $seen as $id => $page ) {
				if ( ! isset( $linked[ $id ] ) && SNN_SEO_Page::front() !== $id && ! SNN_SEO_Page::stands_for( $id ) ) {
					$groups['orphan'][] = $page + array( 'count' => 1, 'detail' => '' );
				}
			}
		}
		foreach ( SNN_SEO_Settings::taxonomies() as $tax ) {
			$terms = SNN_SEO_Settings::tax( $tax )['index'] ? get_terms( array( 'taxonomy' => $tax, 'hide_empty' => true, 'number' => 500 ) ) : array();
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				if ( ! SNN_SEO_Page::field( $term, 'noindex' ) && '' === SNN_SEO_Page::of_term( $term )['description'] ) {
					$groups['term_desc'][] = array( 'id' => 't' . $term->term_id, 'title' => $term->name, 'type' => get_taxonomy( $tax )->labels->singular_name, 'edit' => (string) get_edit_term_link( $term ), 'view' => (string) get_term_link( $term ), 'count' => 1, 'detail' => '' );
				}
			}
		}
		foreach ( self::catalog() as $id => $c ) {
			if ( 'fix' === $c[0] ) {
				$troubled += array_fill_keys( array_column( $groups[ $id ] ?? array(), 'id' ), true );
			}
		}
		$list = array();
		foreach ( self::catalog() as $id => $c ) {
			if ( ! empty( $groups[ $id ] ) ) {
				$list[] = array( 'id' => $id, 'level' => $c[0], 'label' => $c[1], 'why' => $c[2], 'total' => count( $groups[ $id ] ), 'pages' => array_slice( $groups[ $id ], 0, 100 ) );
			}
		}
		$counts = array_sum( array_map( function ( $type ) {
			return (int) wp_count_posts( $type )->publish;
		}, SNN_SEO_Settings::post_types() ) );
		return array( 'total' => $total, 'more' => $total >= self::MOST ? max( 0, $counts - $total ) : 0, 'hidden' => $hidden, 'found' => get_option( 'blog_public' ) ? $total - $hidden : 0, 'troubled' => count( $troubled ), 'groups' => $list, 'stale' => $stale, 'last' => $last, 'setup' => self::setup() );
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
		if ( $s['author_index'] && 1 === count( get_users( array( 'has_published_posts' => array( 'post' ), 'number' => 2, 'fields' => 'ID' ) ) ) ) {
			$out[] = array( 'level' => 'hint', 'text' => __( 'One person writes all posts, so the author page repeats the blog. Hide it from search results.', 'snn' ), 'tab' => 'texts', 'action' => __( 'Titles', 'snn' ) );
		}
		if ( '' !== $s['robots_own'] && ! preg_match( '/^\s*sitemap:/mi', $s['robots_own'] ) ) {
			$out[] = array( 'level' => 'hint', 'text' => __( 'Your own robots.txt does not name the sitemap.', 'snn' ), 'tab' => 'crawling', 'action' => 'robots.txt' );
		}
		if ( preg_match( '/^\s*user-agent:\s*\*\s*\R(?:\s*(?:#.*)?\R)*\s*disallow:\s*\/\s*$/mi', $s['robots_own'] ) ) {
			$out[] = array( 'level' => 'fix', 'text' => __( 'Your own robots.txt keeps every search engine away.', 'snn' ), 'tab' => 'crawling', 'action' => 'robots.txt' );
		}
		if ( ! $s['image'] && ! $s['share_auto'] ) {
			$out[] = array( 'level' => 'hint', 'text' => __( 'Choose a picture for shared pages that have none.', 'snn' ), 'tab' => 'sharing', 'action' => __( 'Share picture', 'snn' ) );
		}
		return $out;
	}
}

<?php
/**
 * What crawlers are told: robots.txt with switches for AI services, llms.txt, and IndexNow (Bing, Yandex, Seznam and
 * others learn of a changed page at once).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Crawlers {

	/** AI crawlers by what they do. Training: collects texts for models. Search: finds pages to answer with a link. */
	const TRAIN  = array( 'GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent', 'Amazonbot', 'MistralAI-Training', 'AI2Bot', 'Bytespider' );
	const SEARCH = array( 'OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'MistralAI-Index', 'MistralAI-User', 'meta-webindexer', 'meta-externalfetcher', 'DuckAssistBot', 'Amzn-SearchBot', 'Amzn-User', 'YouBot' );
	/** The shared word for "no training" (IETF draft): Bing reads it from February 2027, Google plans to in 2027. */
	const SHARED = '__usage_ai-training';

	const QUEUE = 'snn_seo_indexnow';
	const LOG   = 'snn_seo_indexnow_log';

	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 20, 2 );
		add_action( 'parse_request', array( __CLASS__, 'route' ), 1 );
		add_action( 'transition_post_status', array( __CLASS__, 'changed' ), 10, 3 );
		add_action( self::QUEUE, array( __CLASS__, 'send' ) );
		add_filter( 'woocommerce_enable_llms_txt', array( __CLASS__, 'woo_llms' ) );
	}

	/** WooCommerce writes an llms.txt of its own when there is no other. */
	public static function woo_llms( $on ) {
		return SNN_SEO::on() && ! SNN_SEO_Settings::get( 'llms_woo' ) ? false : $on;
	}

	/** What Bing is told on each page: list of rules. Allowed is the default and says nothing. */
	public static function bing() {
		$out = array();
		if ( ! SNN_SEO_Settings::get( 'bots_train' ) ) {
			$out[] = 'ai-training:disallow';
		}
		$answers = array( 'own' => 'ai-grounding:disallowextended', 'no' => 'ai-grounding:disallow' )[ SNN_SEO_Settings::get( 'bing_answers' ) ] ?? '';
		if ( '' !== $answers ) {
			$out[] = $answers;
		}
		return $out;
	}

	public static function robots( $output, $public ) {
		if ( ! SNN_SEO::on() || ! $public ) {
			return $output;
		}
		$s = SNN_SEO_Settings::all();
		if ( '' !== $s['robots_own'] ) {
			return $s['robots_own'] . "\n";
		}
		$output = trim( preg_replace( '/^Sitemap:.*$/mi', '', (string) $output ) ) . "\n";
		if ( ! $s['bots_train'] ) {
			$output .= "\nUser-agent: " . self::SHARED . "\nDisallow: /\n";
		}
		foreach ( array( 'bots_train' => self::TRAIN, 'bots_search' => self::SEARCH ) as $key => $bots ) {
			if ( ! $s[ $key ] ) {
				$output .= "\n" . implode( "\n", preg_filter( '/^/', 'User-agent: ', $bots ) ) . "\nDisallow: /\n";
			}
		}
		if ( SNN_SEO_Sitemap::active() ) {
			$output .= "\nSitemap: " . SNN_SEO_Sitemap::url() . "\n";
		}
		return $output;
	}

	/** The file as it is served now, for the settings screen. */
	public static function robots_now() {
		$path = (string) wp_parse_url( site_url(), PHP_URL_PATH );
		$base = "User-agent: *\nDisallow: $path/wp-admin/\nAllow: $path/wp-admin/admin-ajax.php\n";
		return (string) apply_filters( 'robots_txt', $base, true );
	}

	public static function route( $wp ) {
		$path = (string) $wp->request;
		if ( ! SNN_SEO::on() ) {
			return;
		}
		$key = SNN_SEO_Settings::get( 'indexnow_key' );
		if ( 'llms.txt' === $path && SNN_SEO_Settings::get( 'llms' ) ) {
			$text = self::llms();
		} elseif ( '' !== $key && $key . '.txt' === $path && SNN_SEO_Settings::get( 'indexnow' ) ) {
			$text = $key;
		} else {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text.
		exit;
	}

	/** llms.txt: the owner's text, or a list of the findable pages with their descriptions. */
	public static function llms() {
		$own = SNN_SEO_Settings::get( 'llms_own' );
		if ( '' !== $own ) {
			return $own . "\n";
		}
		$out = '# ' . get_bloginfo( 'name' ) . "\n";
		if ( '' !== get_bloginfo( 'description' ) ) {
			$out .= "\n> " . get_bloginfo( 'description' ) . "\n";
		}
		foreach ( SNN_SEO_Settings::post_types() as $type ) {
			if ( ! SNN_SEO_Settings::type( $type )['index'] ) {
				continue;
			}
			$lines = '';
			foreach ( get_posts( array( 'post_type' => $type, 'posts_per_page' => 200, 'orderby' => 'modified', 'has_password' => false ) ) as $post ) {
				if ( '' === SNN_SEO_Page::hidden( $post ) ) {
					$desc   = SNN_SEO_Page::of_post( $post )['description'];
					$lines .= '- [' . str_replace( array( '[', ']' ), '', SNN_SEO_Text::plain( get_the_title( $post ) ) ) . '](' . get_permalink( $post ) . ')' . ( '' !== $desc ? ': ' . $desc : '' ) . "\n";
				}
			}
			if ( '' !== $lines ) {
				$out .= "\n## " . get_post_type_object( $type )->labels->name . "\n\n" . $lines;
			}
		}
		return $out;
	}

	/** A page was published, changed or taken away: collected for half a minute, then sent once. */
	public static function changed( $new, $old, $post ) {
		if ( ( 'publish' !== $new && 'publish' !== $old ) || ! SNN_SEO::on() || ! SNN_SEO_Settings::get( 'indexnow' ) || ! get_option( 'blog_public' ) || ! in_array( $post->post_type, SNN_SEO_Settings::post_types(), true ) || SNN_SEO_Page::hidden( $post ) ) {
			return;
		}
		$url = 'publish' === $new ? get_permalink( $post ) : str_replace( '__trashed', '', (string) get_permalink( $post ) );
		if ( false !== strpos( $url, '?' ) ) {
			return;
		}
		$list   = (array) get_option( self::QUEUE, array() );
		$list[] = $url;
		if ( class_exists( 'SNN_TR_Languages' ) && 'publish' === $new ) {
			foreach ( array_keys( SNN_TR_Languages::targets() ) as $lang ) {
				if ( SNN_TR_Store::is_live( $post->ID, $lang ) ) {
					$list[] = SNN_TR_Front::url( $url, $lang );
				}
			}
		}
		update_option( self::QUEUE, array_slice( array_values( array_unique( $list ) ), -1000 ), false );
		if ( ! wp_next_scheduled( self::QUEUE ) ) {
			wp_schedule_single_event( time() + 30, self::QUEUE );
		}
	}

	public static function send() {
		$list = array_filter( (array) get_option( self::QUEUE, array() ) );
		delete_option( self::QUEUE );
		if ( ! $list || ! SNN_SEO_Settings::get( 'indexnow' ) ) {
			return;
		}
		$key = SNN_SEO_Settings::get( 'indexnow_key' );
		$answer = wp_remote_post(
			'https://api.indexnow.org/indexnow',
			array(
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'timeout' => 15,
				'body'    => wp_json_encode( array( 'host' => wp_parse_url( home_url(), PHP_URL_HOST ), 'key' => $key, 'keyLocation' => home_url( '/' . $key . '.txt' ), 'urlList' => array_values( $list ) ) ),
			)
		);
		$code = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		$log  = array_slice( (array) get_option( self::LOG, array() ), 0, 19 );
		array_unshift( $log, array( 'time' => time(), 'count' => count( $list ), 'first' => reset( $list ), 'code' => $code, 'note' => is_wp_error( $answer ) ? mb_substr( sanitize_text_field( $answer->get_error_message() ), 0, 200 ) : '' ) );
		update_option( self::LOG, $log, false );
	}
}

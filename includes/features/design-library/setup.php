<?php
/**
 * Website Setup: the first steps after the theme is switched on. Choices on the left, the website itself on the right,
 * drawn by the same code that draws the finished pages. Nothing is saved before the last step; what was there before is
 * kept, so the setup can be taken back and run again. Docs: docs/design-library.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Setup {

	const OPTION = 'snn_setup';
	const PAGE   = 'snn-setup';
	const NONCE  = 'snn_setup_preview';

	/** The sections of the start page and the layouts each one can have. */
	const SECTIONS = array(
		'hero'     => array( 'hero-split', 'hero-centred', 'hero-large', 'hero-card', 'hero-photo' ),
		'services' => array( 'services-cards', 'services-bento', 'services-list' ),
		'story'    => array( 'story-right', 'story-left' ),
		'steps'    => array( 'steps-numbers' ),
		'numbers'  => array( 'numbers-row', 'numbers-lines' ),
		'quote'    => array( 'quote-large', 'quote-card' ),
		'cta'      => array( 'cta-row', 'cta-centred' ),
	);

	const PAGES = array( 'about', 'services', 'work', 'prices', 'team', 'faq', 'blog', 'contact' );
	const GOALS = array( 'enquiries' => 'contact', 'sell' => 'prices', 'bookings' => 'contact', 'publish' => 'blog', 'work' => 'work' );

	/** The page an example trade starts with: palette and background. */
	const COLOURS = array( 'bakery' => array( 'rust', 'cream' ), 'electrician' => array( 'signal', 'white' ), 'law' => array( 'sea', 'cool' ), 'studio' => array( 'neutral', 'white' ), 'software' => array( 'violet', 'white' ), 'business' => array( 'blue', 'white' ) );

	public static function can() {
		return current_user_can( 'manage_options' ) && SNN_Global_Styles::can_edit();
	}

	public static function init() {
		add_action( 'after_switch_theme', function () {
			if ( false === get_option( self::OPTION ) && SNN_Design_Kit::untouched() ) {
				add_option( self::OPTION, array( 'state' => 'new' ), '', true );
			}
		} );
		// Once, for the first administrator who opens the admin area.
		add_action( 'admin_init', function () {
			$s = get_option( self::OPTION );
			if ( is_array( $s ) && 'new' === ( $s['state'] ?? '' ) && ! SNN_Design_Kit::untouched() ) {
				update_option( self::OPTION, array( 'state' => 'offered' ) + $s, true ); // Somebody was faster, for example over MCP.
				return;
			}
			if ( is_array( $s ) && 'new' === ( $s['state'] ?? '' ) && self::can() && ! wp_doing_ajax() && ! isset( $_GET['activate-multi'] ) && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security
				update_option( self::OPTION, array( 'state' => 'offered' ), true );
				wp_safe_redirect( self::url() );
				exit;
			}
		} );
		add_action( 'admin_menu', function () {
			add_submenu_page( 'snn-settings', __( 'Website Setup', 'snn' ), __( 'Website Setup', 'snn' ), 'manage_options', self::PAGE, function () {
				echo '<div id="snn-setup"></div>';
			} );
		} );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_body_class', fn( $c ) => self::here() ? $c . ' snn-setup-app ' : $c );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/setup', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => array( __CLASS__, 'can' ) ) );
		} );
		add_action( 'init', array( __CLASS__, 'preview_start' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'preview' ), 0 );
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	private static function here() {
		return self::PAGE === ( $_GET['page'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	/* ------------------------------------------------------------------
	 * Choices
	 * ---------------------------------------------------------------- */

	/** Ready designs: name, fonts and sizes, layouts, tones. The colours are the person's, chosen before. */
	public static function designs() {
		$d = fn( $name, $pair, $text, $space, $shape, $head, array $layouts, array $tones ) => array( 'name' => $name, 'kit' => compact( 'pair', 'text', 'space', 'shape' ), 'header' => $head, 'layouts' => array_combine( array_keys( self::SECTIONS ), $layouts ), 'tones' => $tones );
		return array(
			'plain'     => $d( __( 'Plain', 'snn' ), 'clear', 'm', 'normal', 'soft', 'header-row', array( 'hero-split', 'services-cards', 'story-right', 'steps-numbers', 'numbers-row', 'quote-card', 'cta-row' ), array( 'services' => 'soft', 'cta' => 'accent' ) ),
			'warm'      => $d( __( 'Warm', 'snn' ), 'warm', 'l', 'normal', 'soft', 'header-centred', array( 'hero-split', 'services-cards', 'story-left', 'steps-numbers', 'numbers-lines', 'quote-large', 'cta-centred' ), array( 'quote' => 'soft', 'cta' => 'dark' ) ),
			'bold'      => $d( __( 'Bold', 'snn' ), 'strong', 'm', 'airy', 'sharp', 'header-row', array( 'hero-large', 'services-list', 'story-right', 'steps-numbers', 'numbers-lines', 'quote-large', 'cta-centred' ), array( 'numbers' => 'dark' ) ),
			'classic'   => $d( __( 'Classic', 'snn' ), 'classic', 'm', 'normal', 'sharp', 'header-row', array( 'hero-card', 'services-list', 'story-left', 'steps-numbers', 'numbers-row', 'quote-large', 'cta-row' ), array( 'story' => 'soft', 'cta' => 'dark' ) ),
			'compact'   => $d( __( 'Compact', 'snn' ), 'strong', 'm', 'tight', 'sharp', 'header-row', array( 'hero-card', 'services-bento', 'story-right', 'steps-numbers', 'numbers-row', 'quote-card', 'cta-row' ), array( 'numbers' => 'dark', 'cta' => 'accent' ) ),
			'elegant'   => $d( __( 'Elegant', 'snn' ), 'light', 'l', 'airy', 'round', 'header-centred', array( 'hero-centred', 'services-cards', 'story-left', 'steps-numbers', 'numbers-lines', 'quote-large', 'cta-centred' ), array( 'quote' => 'soft' ) ),
			'modern'    => $d( __( 'Modern', 'snn' ), 'clear', 'm', 'normal', 'round', 'header-row', array( 'hero-centred', 'services-bento', 'story-right', 'steps-numbers', 'numbers-row', 'quote-large', 'cta-centred' ), array( 'services' => 'soft', 'cta' => 'accent' ) ),
			'technical' => $d( __( 'Technical', 'snn' ), 'technical', 's', 'tight', 'sharp', 'header-row', array( 'hero-large', 'services-list', 'story-right', 'steps-numbers', 'numbers-lines', 'quote-card', 'cta-row' ), array( 'numbers' => 'soft' ) ),
			'poster'    => $d( __( 'Poster', 'snn' ), 'strong', 'l', 'normal', 'soft', 'header-row', array( 'hero-photo', 'services-cards', 'story-left', 'steps-numbers', 'numbers-row', 'quote-large', 'cta-row' ), array( 'hero' => 'dark', 'cta' => 'accent' ) ),
		);
	}

	/** The choices to start with, for a trade. */
	public static function start( $trade = 'business' ) {
		$trade  = isset( self::COLOURS[ $trade ] ) ? $trade : 'business';
		$design = SNN_Patterns_Content::trades()[ $trade ]['designs'][0];
		$pal    = SNN_Design_Kit::palettes()[ self::COLOURS[ $trade ][0] ];
		return array(
			'trade'   => $trade,
			'goal'    => 'enquiries',
			'name'    => '',
			'design'  => $design,
			'kit'     => array( 'ground' => self::COLOURS[ $trade ][1], 'primary' => $pal[1], 'accent' => $pal[2] ) + self::designs()[ $design ]['kit'],
			'header'  => self::designs()[ $design ]['header'],
			'layouts' => self::designs()[ $design ]['layouts'],
			'tones'   => self::designs()[ $design ]['tones'],
			'off'     => array( 'steps' ),
			'pages'   => array( 'about', 'services', 'contact' ),
			'legal'   => true,
			'details' => array( 'phone' => '', 'email' => '', 'address' => '', 'hours' => '' ),
		);
	}

	/** Choices as the browser sends them, cleaned. */
	public static function clean( $in ) {
		$in   = is_array( $in ) ? $in : array();
		$text = fn( $v, $n ) => is_scalar( $v ) ? mb_substr( sanitize_text_field( (string) $v ), 0, $n ) : '';
		$one  = fn( $v, array $known, $else ) => is_string( $v ) && in_array( $v, $known, true ) ? $v : $else;
		$s    = self::start( $one( $in['trade'] ?? '', array_keys( self::COLOURS ), 'business' ) );
		$s['goal']   = $one( $in['goal'] ?? '', array_keys( self::GOALS ), 'enquiries' );
		$s['name']   = $text( $in['name'] ?? '', 80 );
		$s['design'] = $one( $in['design'] ?? '', array_keys( self::designs() ), $s['design'] );
		$d           = self::designs()[ $s['design'] ];
		$s['kit']    = SNN_Design_Kit::clean( ( is_array( $in['kit'] ?? null ) ? $in['kit'] : array() ) + $d['kit'] + $s['kit'] );
		$s['header'] = $one( $in['header'] ?? '', array( 'header-row', 'header-centred' ), $d['header'] );
		foreach ( self::SECTIONS as $id => $layouts ) {
			$s['layouts'][ $id ] = $one( $in['layouts'][ $id ] ?? '', $layouts, $d['layouts'][ $id ] );
		}
		$s['tones'] = array();
		foreach ( is_array( $in['tones'] ?? null ) ? $in['tones'] : $d['tones'] as $id => $tone ) {
			if ( isset( self::SECTIONS[ $id ] ) && in_array( $tone, SNN_Patterns::TONES, true ) ) {
				$s['tones'][ $id ] = $tone;
			}
		}
		$s['off']   = array_values( array_intersect( array_keys( self::SECTIONS ), is_array( $in['off'] ?? null ) ? $in['off'] : $s['off'] ) );
		$s['pages'] = array_values( array_intersect( self::PAGES, is_array( $in['pages'] ?? null ) ? $in['pages'] : $s['pages'] ) );
		$s['legal'] = ! isset( $in['legal'] ) || rest_sanitize_boolean( $in['legal'] );
		foreach ( array_keys( $s['details'] ) as $key ) {
			$s['details'][ $key ] = $text( $in['details'][ $key ] ?? '', 160 );
		}
		if ( '' !== $s['details']['email'] && ! is_email( $s['details']['email'] ) ) {
			$s['details']['email'] = '';
		}
		return $s;
	}

	/* ------------------------------------------------------------------
	 * The website, as block objects
	 * ---------------------------------------------------------------- */

	/** Whether the imprint has what it needs to be public: name, address and email. */
	private static function imprint_ready( array $s ) {
		return $s['legal'] && '' !== $s['name'] && '' !== $s['details']['address'] && '' !== $s['details']['email'];
	}

	/** What every section may use: the main button, ways to reach the business, the menu. $url: page => address. */
	private static function context( array $s, array $url, $examples ) {
		$k    = SNN_Patterns_Content::common();
		$goal = isset( $url[ self::GOALS[ $s['goal'] ] ] ) ? $s['goal'] : 'enquiries';
		$tel  = preg_replace( '/[^0-9+]/', '', $s['details']['phone'] );
		// Without the page of the goal: the contact page, then an email, then the phone. Never a button that leads nowhere.
		$to   = $url[ self::GOALS[ $goal ] ] ?? ( $s['details']['email'] ? 'mailto:' . $s['details']['email'] : ( $tel ? 'tel:' . $tel : '' ) );
		$title = fn( $p ) => array( $k['pages'][ $p ][0], $url[ $p ] );
		$legal = array();
		if ( $s['legal'] && isset( $url['imprint'] ) && ( $examples || self::imprint_ready( $s ) ) ) {
			$legal[] = $title( 'imprint' );
		}
		if ( $s['legal'] && $examples ) {
			$legal[] = $title( 'privacy' );
		}
		return array(
			'go'      => $to ? array( $k['goals'][ $goal ], $to ) : false,
			'more'    => isset( $url['about'] ) ? array( $k['more'], $url['about'] ) : false,
			'contact' => SNN_Patterns_Content::contact( $s['details'], $examples ),
			'menu'    => array_map( $title, array_values( array_filter( $s['pages'], fn( $p ) => isset( $url[ $p ] ) ) ) ),
			'legal'   => $legal,
		);
	}

	private static function page( array $s, $page, array $x ) {
		$k    = SNN_Patterns_Content::common();
		$c    = fn( $kind ) => SNN_Patterns_Content::section( $kind, $s['trade'], $x );
		$bare = fn( $kind ) => array( 'title' => '', 'text' => '' ) + $c( $kind );
		$tone = fn( $id ) => $s['tones'][ $id ] ?? 'light';
		$out  = array();
		$add  = function ( $layout, $content, $tone = 'light' ) use ( &$out ) {
			array_push( $out, ...SNN_Patterns::nodes( $layout, $content, $tone ) );
		};
		if ( 'home' === $page ) {
			foreach ( $s['layouts'] as $id => $layout ) {
				if ( ! in_array( $id, $s['off'], true ) ) {
					$add( $layout, $c( $id ), $tone( $id ) );
					$out[ count( $out ) - 1 ]['id'] = 'section-' . $id;
				}
			}
			return $out;
		}
		$cta = fn() => $add( $s['layouts']['cta'], $c( 'cta' ), $tone( 'cta' ) );
		if ( 'imprint' === $page ) {
			$d     = $s['details'];
			$i     = $k['imprint'];
			$lines = fn( array $l ) => implode( '<br>', array_map( 'esc_html', array_filter( $l ) ) );
			$add( 'text-plain', array( 'title' => $k['pages']['imprint'][0], 'items' => array( array( $i[0], $lines( array( $s['name'], $d['address'] ) ) ), array( $i[1], $lines( array( $d['phone'], $d['email'] ) ) ), array( $i[2], $i[3] ), array( $i[4], $i[5] ) ) ) );
			return $out;
		}
		if ( 'privacy' === $page ) {
			$add( 'text-plain', array( 'title' => $k['pages']['privacy'][0], 'text' => $k['privacy'][0], 'items' => $k['privacy'][1] ) );
			return $out;
		}
		$add( 'title-plain', array( 'title' => $k['pages'][ $page ][0], 'text' => $k['intros'][ $page ] ?? '' ) );
		switch ( $page ) {
			case 'about':
				$add( 'story-left' === $s['layouts']['story'] ? 'story-right' : 'story-left', array( 'picture' => $c( 'hero' )['picture'] ) + $c( 'story' ) );
				$add( $s['layouts']['numbers'], $c( 'numbers' ), $tone( 'numbers' ) );
				$cta();
				break;
			case 'services':
				$add( 'services-list', $bare( 'services' ) );
				$add( 'steps-numbers', $c( 'steps' ), 'soft' );
				$cta();
				break;
			case 'work':
				$add( 'gallery-grid', $c( 'gallery' ) );
				$cta();
				break;
			case 'prices':
				$add( 'pricing-list', $bare( 'prices' ) );
				$add( 'faq-columns', $c( 'faq' ), 'soft' );
				$cta();
				break;
			case 'team':
				$add( 'team-cards', $bare( 'team' ) );
				$cta();
				break;
			case 'faq':
				$add( 'faq-columns', $bare( 'faq' ) );
				$cta();
				break;
			case 'contact':
				$add( 'contact-split', $bare( 'contact' ) );
				break;
		}
		return $out;
	}

	private static function parts( array $s, array $x ) {
		$foot = in_array( $s['design'], array( 'elegant', 'warm' ), true ) ? 'footer-simple' : 'footer-columns';
		return array(
			'header' => SNN_Patterns::nodes( $s['header'], SNN_Patterns_Content::section( 'header', $s['trade'], $x ) ),
			'footer' => SNN_Patterns::nodes( $foot, SNN_Patterns_Content::section( 'footer', $s['trade'], $x ), 'dark' ),
		);
	}

	/* ------------------------------------------------------------------
	 * Preview: /?snn_setup_preview=<nonce>&s=<choices>&p=<page>, only for people who may run the setup
	 * ---------------------------------------------------------------- */

	private static $seen = null;

	/** Global styles as they would be, with the fonts still read from the theme's folder. */
	public static function preview_values( array $kit ) {
		$v    = SNN_Design_Kit::lay( SNN_Design_Kit::base(), $kit );
		$pair = SNN_Design_Kit::pairs()[ $kit['pair'] ];
		$have = array_column( $v['fonts'], 'slug' );
		foreach ( array_unique( array( $pair[1], $pair[2] ) ) as $slug ) {
			if ( isset( SNN_Design_Kit::FONTS[ $slug ] ) && ! in_array( $slug, $have, true ) ) {
				$faces = array();
				foreach ( SNN_Design_Kit::FONTS[ $slug ][1] as $file => $weight ) {
					$faces[] = array( 'weight' => $weight, 'style' => 'normal', 'subset' => 'latin', 'src' => SNN_Design_Kit::fonts_url() . $file, 'format' => 'woff2' );
				}
				$v['fonts'][] = array( 'name' => SNN_Design_Kit::FONTS[ $slug ][0], 'slug' => $slug, 'faces' => $faces );
			}
		}
		return SNN_Global_Styles::sanitize( $v, true );
	}

	public static function preview_start() {
		if ( is_admin() || empty( $_GET['snn_setup_preview'] ) || ! self::can() || ! wp_verify_nonce( sanitize_key( $_GET['snn_setup_preview'] ), self::NONCE ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$raw        = json_decode( (string) base64_decode( strtr( (string) wp_unslash( $_GET['s'] ?? '' ), '-_', '+/' ) ), true ); // phpcs:ignore WordPress.Security, WordPress.PHP.DiscouragedPHPFunctions
		self::$seen = self::clean( $raw );
		$styles     = self::preview_values( self::$seen['kit'] );
		$classes    = SNN_Design_Kit::lay_classes( SNN_Global_Classes::get() );
		SNN_Global_Classes::flush();
		add_filter( 'pre_option_' . SNN_Global_Styles::OPTION, fn() => $styles );
		add_filter( 'pre_option_' . SNN_Global_Classes::OPTION, fn() => $classes );
		$name = self::$seen['name'];
		add_filter( 'pre_option_blogname', fn( $v ) => '' !== $name ? $name : ( SNN_Patterns_Content::trades()[ self::$seen['trade'] ]['business'] ) );
		add_filter( 'show_admin_bar', '__return_false' );
		// What lies over the page of a visitor is not part of the design.
		remove_action( 'wp_enqueue_scripts', 'snn_enqueue_accessibility_widget_head' );
		add_action( 'template_redirect', function () {
			if ( class_exists( 'SNN_Cookie_Consent' ) ) {
				remove_action( 'wp_footer', array( 'SNN_Cookie_Consent', 'banner' ) );
			}
		}, -1 );
	}

	public static function preview() {
		if ( ! self::$seen ) {
			return;
		}
		nocache_headers();
		$s    = self::$seen;
		$page = sanitize_key( $_GET['p'] ?? 'home' ); // phpcs:ignore WordPress.Security.NonceVerification
		$url  = array();
		foreach ( array_merge( array( 'home' ), $s['pages'], $s['legal'] ? array( 'imprint', 'privacy' ) : array() ) as $p ) {
			$url[ $p ] = '#page-' . $p;
		}
		$page  = isset( $url[ $page ] ) && 'blog' !== $page ? $page : 'home';
		$x     = self::context( $s, $url, true );
		$parts = self::parts( $s, $x );
		$draw  = function ( array $nodes ) {
			$markup = SNN_Patterns::markup( $nodes );
			return is_wp_error( $markup ) ? '<pre>' . esc_html( $markup->get_error_message() ) . '</pre>' : do_blocks( $markup );
		};
		// The blocks first: they bring the styles that wp_head() prints.
		$body = '<header class="wp-block-template-part">' . $draw( $parts['header'] ) . '</header><main>' . $draw( self::page( $s, $page, $x ) ) . '</main><footer class="wp-block-template-part">' . $draw( $parts['footer'] ) . '</footer>';
		echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'; // phpcs:ignore WordPress.Security.EscapeOutput
		wp_head();
		echo '</head><body class="' . esc_attr( implode( ' ', get_body_class() ) ) . '">' . $body; // phpcs:ignore WordPress.Security.EscapeOutput -- blocks drawn by WordPress.
		wp_footer();
		echo '<style>.snn-languages-floating{display:none!important}</style><script>document.addEventListener("click",function(e){var a=e.target.closest("a");if(!a)return;e.preventDefault();var m=/#page-([a-z]+)$/.exec(a.getAttribute("href")||"");if(m&&parent!==window)parent.postMessage({snnSetup:m[1]},location.origin)},true)</script></body></html>';
		exit;
	}

	/* ------------------------------------------------------------------
	 * Making the website
	 * ---------------------------------------------------------------- */

	/** The media library's copy of a photo of ours, made once. */
	public static function import_photo( $name ) {
		$found = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_snn_library_photo', 'meta_value' => $name, 'numberposts' => 1, 'fields' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $found ) {
			return (int) $found[0];
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( $name . '.webp' );
		if ( ! $tmp || ! copy( __DIR__ . '/assets/photos/' . $name . '.webp', $tmp ) ) {
			return 0;
		}
		$id = media_handle_sideload( array( 'name' => $name . '.webp', 'tmp_name' => $tmp ), 0 );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		update_post_meta( $id, '_snn_library_photo', $name );
		update_post_meta( $id, '_wp_attachment_image_alt', SNN_Patterns_Content::photos()[ $name ] );
		return (int) $id;
	}

	/** The saved header or footer of this theme: post, or null when the theme's own is used. */
	private static function part_post( $slug ) {
		$t = get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' );
		return $t && $t->wp_id ? get_post( $t->wp_id ) : null;
	}

	/** Makes the website. Returns array( home, pages ) or an error; after an error everything is as before. */
	public static function apply( array $in ) {
		$s   = self::clean( $in );
		$was = get_option( self::OPTION );
		if ( is_array( $was ) && ! empty( $was['before'] ) ) {
			self::undo(); // A second run replaces the first.
		}
		$parts  = array( 'header' => self::part_post( 'header' ), 'footer' => self::part_post( 'footer' ) );
		$before = array(
			'styles'  => get_option( SNN_Global_Styles::OPTION, null ),
			'classes' => get_option( SNN_Global_Classes::OPTION, null ),
			'options' => array(),
			'parts'   => array_map( fn( $p ) => $p ? array( 'id' => $p->ID, 'content' => $p->post_content ) : null, $parts ),
		);
		foreach ( array( 'blogname', 'show_on_front', 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy' ) as $o ) {
			$before['options'][ $o ] = get_option( $o );
		}
		$log  = array( 'state' => 'done', 'time' => time(), 'choices' => $s, 'before' => $before, 'pages' => array(), 'made' => array() ) + ( isset( $was['skipped'] ) ? array( 'skipped' => $was['skipped'] ) : array() );
		$save = function () use ( &$log ) {
			update_option( self::OPTION, $log, false );
		};
		$save(); // Before the first change, so a broken run can be taken back.
		$fail = function ( $error ) {
			self::undo();
			return $error;
		};

		$ok = SNN_Design_Kit::save( $s['kit'] );
		if ( is_wp_error( $ok ) ) {
			return $fail( $ok );
		}
		if ( '' !== $s['name'] ) {
			update_option( 'blogname', $s['name'] );
		}
		// The pages first without content: the buttons and the menu need their addresses.
		$k    = SNN_Patterns_Content::common();
		$ids  = array();
		$url  = array();
		$list = array_merge( array( 'home' ), $s['pages'] );
		if ( $s['legal'] ) {
			$list[] = 'imprint';
			// A privacy page that is there already is kept.
			if ( ! get_post( (int) $before['options']['wp_page_for_privacy_policy'] ) ) {
				$list[] = 'privacy';
			}
		}
		foreach ( $list as $order => $p ) {
			$draft = 'privacy' === $p || ( 'imprint' === $p && ! self::imprint_ready( $s ) );
			$id    = wp_insert_post( array( 'post_type' => 'page', 'post_status' => $draft ? 'draft' : 'publish', 'post_title' => $k['pages'][ $p ][0], 'post_name' => $k['pages'][ $p ][1], 'menu_order' => $order ), true );
			if ( is_wp_error( $id ) ) {
				return $fail( $id );
			}
			$ids[ $p ]          = $id;
			$log['pages'][ $p ] = $id;
			$save();
			$link      = get_permalink( $id );
			$url[ $p ] = '' !== get_option( 'permalink_structure' ) && ! $draft ? '{site_url}' . substr( $link, strlen( untrailingslashit( home_url() ) ) ) : $link;
		}

		SNN_Patterns_Content::$import = array( __CLASS__, 'import_photo' );
		$x = self::context( $s, $url, false );
		foreach ( $ids as $p => $id ) {
			if ( 'blog' === $p ) {
				continue; // WordPress fills it with the posts.
			}
			$markup = SNN_Patterns::markup( self::page( $s, $p, $x ) );
			$done   = is_wp_error( $markup ) ? $markup : wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $markup ) ), true );
			if ( is_wp_error( $done ) ) {
				SNN_Patterns_Content::$import = null;
				return $fail( $done );
			}
		}
		foreach ( self::parts( $s, $x ) as $slug => $nodes ) {
			$markup = SNN_Patterns::markup( $nodes );
			if ( is_wp_error( $markup ) ) {
				SNN_Patterns_Content::$import = null;
				return $fail( $markup );
			}
			if ( $parts[ $slug ] ) {
				$ok = wp_update_post( wp_slash( array( 'ID' => $parts[ $slug ]->ID, 'post_content' => $markup ) ), true );
				if ( is_wp_error( $ok ) ) {
					SNN_Patterns_Content::$import = null;
					return $fail( $ok );
				}
				continue;
			}
			$id = wp_insert_post( wp_slash( array( 'post_type' => 'wp_template_part', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => 'header' === $slug ? __( 'Header', 'snn' ) : __( 'Footer', 'snn' ), 'post_content' => $markup ) ), true );
			if ( is_wp_error( $id ) ) {
				SNN_Patterns_Content::$import = null;
				return $fail( $id );
			}
			wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );
			wp_set_object_terms( $id, $slug, 'wp_template_part_area' );
			$log['made'][ $slug ] = $id;
			$save();
		}
		SNN_Patterns_Content::$import = null;

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids['home'] );
		update_option( 'page_for_posts', $ids['blog'] ?? 0 );
		if ( isset( $ids['privacy'] ) ) {
			update_option( 'wp_page_for_privacy_policy', $ids['privacy'] );
		}
		foreach ( $ids as $id ) {
			$log['stamp'][ $id ] = get_post_field( 'post_modified_gmt', $id );
		}
		// What the setup set, so that taking it back leaves alone what the person changes from now on.
		foreach ( array_keys( $before['options'] ) as $o ) {
			$log['set'][ $o ] = get_option( $o );
		}
		$log['names'] = self::names();
		$save();
		return self::done();
	}

	/** What the last run made: for the last screen and for "Start over". */
	public static function done() {
		$log = get_option( self::OPTION );
		if ( ! is_array( $log ) || empty( $log['before'] ) ) {
			return null;
		}
		$pages   = array();
		$changed = 0;
		foreach ( $log['pages'] as $p => $id ) {
			$post = get_post( $id );
			if ( ! $post || 'trash' === $post->post_status ) {
				continue;
			}
			$new      = isset( $log['stamp'][ $id ] ) && $log['stamp'][ $id ] !== $post->post_modified_gmt;
			$changed += $new ? 1 : 0;
			$pages[]  = array( 'title' => get_the_title( $post ), 'edit' => get_edit_post_link( $id, 'raw' ), 'view' => 'publish' === $post->post_status ? get_permalink( $id ) : '', 'draft' => 'publish' !== $post->post_status );
		}
		// A privacy page that was there before (WordPress brings a draft) belongs on the list, but is not ours to take back.
		$own = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $log['choices']['legal'] && $own && ! in_array( $own, $log['pages'], true ) && get_post( $own ) ) {
			$pages[] = array( 'title' => get_the_title( $own ), 'edit' => get_edit_post_link( $own, 'raw' ), 'view' => 'publish' === get_post_status( $own ) ? get_permalink( $own ) : '', 'draft' => 'publish' !== get_post_status( $own ) );
		}
		return array( 'home' => home_url( '/' ), 'pages' => $pages, 'changed' => $changed, 'time' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $log['time'] ), 'parts' => admin_url( 'site-editor.php?p=' . rawurlencode( '/pattern' ) . '&postType=wp_template_part' ) );
	}

	/** The lists of a design a person can add to: list => key of a row. */
	const LISTS = array( 'colors' => 'slug', 'variables' => 'name', 'fonts' => 'slug' );

	/** The names of everything in the design now. */
	private static function names() {
		$v   = SNN_Global_Styles::get_values();
		$out = array( 'classes' => array_column( SNN_Global_Classes::get()['classes'], 'id' ) );
		foreach ( self::LISTS as $list => $key ) {
			$out[ $list ] = array_column( $v[ $list ] ?? array(), $key );
		}
		return $out;
	}

	/** What came into the design after the setup, made by a person: rows by list. */
	private static function later( array $names ) {
		$v   = SNN_Global_Styles::get_values() + array( 'classes' => array() );
		$out = array( 'classes' => array_filter( SNN_Global_Classes::get()['classes'], fn( $c ) => ! in_array( $c['id'], $names['classes'], true ) ) );
		foreach ( self::LISTS as $list => $key ) {
			$out[ $list ] = array_filter( $v[ $list ] ?? array(), fn( $r ) => ! in_array( $r[ $key ], $names[ $list ], true ) );
		}
		return array_filter( $out );
	}

	/** Puts those rows back after the design before the setup was restored. */
	private static function keep( array $later, array $categories ) {
		if ( ! empty( $later['classes'] ) ) {
			$store = SNN_Global_Classes::get();
			$have  = array_merge( array_column( $store['classes'], 'id' ), array_column( $store['classes'], 'name' ) );
			$known = array_column( $store['categories'] ?? array(), 'id' );
			foreach ( $later['classes'] as $c ) {
				if ( ! array_intersect( array( $c['id'], $c['name'] ), $have ) ) {
					$store['classes'][] = $c;
				}
				foreach ( $categories as $cat ) {
					if ( ( $c['category'] ?? '' ) === $cat['id'] && ! in_array( $cat['id'], $known, true ) ) {
						$store['categories'][] = $cat;
						$known[]               = $cat['id'];
					}
				}
			}
			SNN_Global_Classes::save( $store );
			SNN_Global_Classes::flush();
		}
		unset( $later['classes'] );
		if ( $later ) {
			$v = SNN_Global_Styles::get_values();
			foreach ( $later as $list => $rows ) {
				$have = array_column( $v[ $list ] ?? array(), self::LISTS[ $list ] );
				foreach ( $rows as $row ) {
					if ( ! in_array( $row[ self::LISTS[ $list ] ], $have, true ) ) {
						$v[ $list ][] = $row;
						if ( ! empty( $row['category'] ) && ! in_array( $row['category'], $v['categories'] ?? array(), true ) ) {
							$v['categories'][] = $row['category'];
						}
					}
				}
			}
			SNN_Global_Styles::save( $v );
		}
	}

	/**
	 * Takes the last run back: its pages go to the trash, header, footer, start page and design are as before. What the
	 * person added or chose after the run (colors, classes, another start page, another site title) stays.
	 */
	public static function undo() {
		$log = get_option( self::OPTION );
		if ( ! is_array( $log ) || empty( $log['before'] ) ) {
			return false;
		}
		$b     = $log['before'];
		$set   = $log['set'] ?? array();
		$own   = fn( $o ) => isset( $set[ $o ] ) && (string) get_option( $o ) !== (string) $set[ $o ];
		$front = $own( 'page_on_front' ) || $own( 'show_on_front' );
		foreach ( $b['options'] as $o => $value ) {
			if ( in_array( $o, array( 'page_on_front', 'show_on_front' ), true ) ? ! $front : ! $own( $o ) ) {
				update_option( $o, $value );
			}
		}
		$later      = isset( $log['names'] ) ? self::later( $log['names'] ) : array();
		$categories = SNN_Global_Classes::get()['categories'] ?? array();
		foreach ( $log['pages'] as $id ) {
			if ( get_post( $id ) ) {
				wp_trash_post( $id );
			}
		}
		foreach ( $log['made'] as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( $b['parts'] as $part ) {
			if ( $part && get_post( $part['id'] ) ) {
				wp_update_post( wp_slash( array( 'ID' => $part['id'], 'post_content' => $part['content'] ) ) );
			}
		}
		foreach ( array( SNN_Global_Styles::OPTION => $b['styles'], SNN_Global_Classes::OPTION => $b['classes'] ) as $o => $value ) {
			if ( null === $value ) {
				delete_option( $o );
			} else {
				update_option( $o, $value, true );
			}
		}
		SNN_Global_Classes::flush();
		self::keep( $later, $categories );
		SNN_Design_History::record();
		update_option( self::OPTION, array( 'state' => 'offered', 'choices' => $log['choices'] ) + ( isset( $log['skipped'] ) ? array( 'skipped' => $log['skipped'] ) : array() ), false );
		return true;
	}

	/** Without the setup: a neutral design on an untouched website, only the missing names on any other. */
	public static function skip() {
		$fresh = SNN_Design_Kit::untouched();
		$pal   = SNN_Design_Kit::palettes()['neutral'];
		$ok    = SNN_Design_Kit::save( array( 'primary' => $pal[1], 'accent' => $pal[2] ) + SNN_Design_Kit::START, ! $fresh );
		if ( ! is_wp_error( $ok ) && $fresh ) {
			$log            = get_option( self::OPTION );
			$log            = is_array( $log ) ? $log : array( 'state' => 'offered' );
			$log['skipped'] = self::mark();
			update_option( self::OPTION, $log, false );
		}
		return is_wp_error( $ok ) ? $ok : array( 'fresh' => $fresh );
	}

	private static function mark() {
		return md5( wp_json_encode( array( get_option( SNN_Global_Styles::OPTION ), array_column( SNN_Global_Classes::get()['classes'], null, 'id' ) ) ) );
	}

	/** Whether nobody has made a design here: nothing saved, or only the neutral one of "Skip". */
	private static function fresh() {
		$log = get_option( self::OPTION );
		return SNN_Design_Kit::untouched() || ( isset( $log['skipped'] ) && self::mark() === $log['skipped'] );
	}

	/** One run at a time: a second click or a second window waits for the first. */
	private static function alone( callable $run ) {
		$lock = 'snn_setup_lock';
		if ( ! add_option( $lock, time(), '', false ) ) {
			if ( time() - (int) get_option( $lock ) < 180 ) {
				return new WP_Error( 'snn_setup_busy', __( 'The setup is still working. Please wait a moment and load this page again.', 'snn' ), array( 'status' => 409 ) );
			}
			update_option( $lock, time(), false ); // The run before broke off.
		}
		try {
			return $run();
		} finally {
			delete_option( $lock );
		}
	}

	public static function route( WP_REST_Request $r ) {
		switch ( $r['do'] ) {
			case 'css':
				$s = self::clean( $r['choices'] );
				return array( 'css' => SNN_Global_Styles::site_css( self::preview_values( $s['kit'] ) ), 'colors' => SNN_Design_Kit::colors( $s['kit'] ) );
			case 'apply':
				return self::alone( fn() => self::apply( (array) $r['choices'] ) );
			case 'undo':
				return self::alone( fn() => array( 'undone' => self::undo() ) );
			case 'skip':
				return self::skip();
		}
		return new WP_Error( 'snn_setup', __( 'Nothing arrived. Please try again.', 'snn' ), array( 'status' => 400 ) );
	}

	/* ------------------------------------------------------------------
	 * The screen
	 * ---------------------------------------------------------------- */

	public static function assets() {
		if ( ! self::here() || ! self::can() ) {
			return;
		}
		$dir = 'includes/features/design-library/assets/';
		wp_enqueue_style( 'snn-setup', SNN_URL . $dir . 'setup.css', array( 'dashicons' ), (string) filemtime( SNN_PATH . $dir . 'setup.css' ) );
		$faces = '';
		foreach ( SNN_Design_Kit::FONTS as $font ) {
			foreach ( $font[1] as $file => $weight ) {
				$faces .= '@font-face{font-family:"SNN ' . $font[0] . '";src:url(' . SNN_Design_Kit::fonts_url() . $file . ') format("woff2");font-weight:' . $weight . ';font-display:swap}';
			}
		}
		wp_add_inline_style( 'snn-setup', $faces );
		wp_enqueue_script( 'snn-setup', SNN_URL . $dir . 'setup.js', array( 'wp-i18n', 'wp-api-fetch' ), (string) filemtime( SNN_PATH . $dir . 'setup.js' ), true );
		wp_set_script_translations( 'snn-setup', 'snn', SNN_PATH . 'languages' );
		$k      = SNN_Patterns_Content::common();
		$trades = array();
		foreach ( SNN_Patterns_Content::trades() as $id => $t ) {
			$trades[ $id ] = array( 'name' => $t['name'], 'business' => $t['business'], 'designs' => $t['designs'], 'start' => self::start( $id ) );
		}
		$log  = get_option( self::OPTION );
		$name = get_option( 'blogname' );
		wp_add_inline_script( 'snn-setup', 'window.snnSetup = ' . wp_json_encode( array(
			'preview'  => add_query_arg( 'snn_setup_preview', wp_create_nonce( self::NONCE ), home_url( '/' ) ),
			'trades'   => $trades,
			'designs'  => self::designs(),
			'palettes' => SNN_Design_Kit::palettes(),
			'grounds'  => SNN_Design_Kit::grounds(),
			'pairs'    => SNN_Design_Kit::pairs(),
			'fonts'    => array_map( fn( $f ) => $f[0], SNN_Design_Kit::FONTS ),
			'text'     => SNN_Design_Kit::TEXT,
			'shape'    => SNN_Design_Kit::SHAPE,
			'sections' => self::SECTIONS,
			'layouts'  => array_map( fn( $p ) => $p[0], SNN_Patterns::all() ),
			'pages'    => array_map( fn( $p ) => $p[0], $k['pages'] ),
			'pagelist' => self::PAGES,
			'goals'    => self::GOALS,
			'sample'   => $k['sample'],
			'saved'    => is_array( $log ) && isset( $log['choices'] ) ? self::clean( $log['choices'] ) : null,
			'done'     => self::done(),
			'fresh'    => self::fresh(),
			'ready'    => SNN_Design_Kit::ready(),
			'name'     => in_array( $name, array( 'WordPress', '' ), true ) ? '' : $name,
			'german'   => SNN_Patterns_Content::german(),
			'admin'    => admin_url(),
			'newPage'  => admin_url( 'post-new.php?post_type=page' ),
		) ) . ';', 'before' );
	}
}

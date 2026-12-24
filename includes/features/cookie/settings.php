<?php
/**
 * The settings of the cookie banner: one option (SNN_OPTIONS), one shape. Settings of the first version are read as they
 * are and written in the new shape with the next save; every service keeps the key its choice is stored under.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Cookie_Settings {

	const V       = 2;
	const HISTORY = 'snn_cookie_history';

	/** The texts a visitor sees. An empty one stands for the default, in the language of the page. */
	const TEXTS = array( 'title', 'text', 'accept', 'deny', 'choose', 'save', 'link', 'cover', 'legal' );

	/** The kinds of services, in the order of the banner. */
	public static function kinds() {
		return array(
			'necessary'  => __( 'Necessary', 'snn' ),
			'functional' => __( 'Functional', 'snn' ),
			'statistics' => __( 'Statistics', 'snn' ),
			'marketing'  => __( 'Marketing', 'snn' ),
		);
	}

	public static function layouts() {
		return array(
			'box'          => __( 'Card', 'snn' ),
			'bar'          => __( 'Bar', 'snn' ),
			'floating_bar' => __( 'Floating bar', 'snn' ),
			'modal'        => __( 'Window', 'snn' ),
			'panel'        => __( 'Side panel', 'snn' ),
		);
	}

	/** Ready looks. A look fills these values; each can be changed afterwards. "site" takes the colours of the website. */
	public static function presets() {
		$look = fn( $label, $bg, $text, $accent, $on, $radius, $button, $more = array() ) => array(
			'label'  => $label,
			'values' => $more + array( 'bg' => $bg, 'text' => $text, 'accent' => $accent, 'on' => $on, 'radius' => $radius, 'button_radius' => $button, 'shadow' => 'soft', 'border' => false, 'opacity' => 1, 'blur' => 0 ),
		);
		$site = self::site_colors();
		return array(
			'paper'    => $look( __( 'Paper', 'snn' ), '#ffffff', '#15171c', '#15171c', '#ffffff', 16, 10 ),
			'site'     => $look( __( 'Your website', 'snn' ), $site['bg'], $site['text'], $site['accent'], $site['on'], 12, 8 ),
			'ink'      => $look( __( 'Ink', 'snn' ), '#15171c', '#f3f4f7', '#ffffff', '#15171c', 16, 10 ),
			'glass'    => $look( __( 'Glass', 'snn' ), '#ffffff', '#15171c', '#15171c', '#ffffff', 22, 12, array( 'opacity' => 0.84, 'blur' => 24, 'border' => true ) ),
			'midnight' => $look( __( 'Midnight glass', 'snn' ), '#10131f', '#f1f3ff', '#f1f3ff', '#10131f', 22, 12, array( 'opacity' => 0.86, 'blur' => 24, 'border' => true ) ),
			'swiss'    => $look( __( 'Swiss', 'snn' ), '#ffffff', '#000000', '#000000', '#ffffff', 0, 0, array( 'shadow' => 'none', 'border' => true ) ),
			'linen'    => $look( __( 'Linen', 'snn' ), '#f5efe4', '#2c2318', '#2c2318', '#f5efe4', 20, 999 ),
			'forest'   => $look( __( 'Forest', 'snn' ), '#12332b', '#eaf4ee', '#d8ef86', '#12332b', 16, 10 ),
			'cobalt'   => $look( __( 'Cobalt', 'snn' ), '#1e3fd8', '#ffffff', '#ffffff', '#1e3fd8', 16, 10 ),
			'rose'     => $look( __( 'Rose', 'snn' ), '#fff2f4', '#46111f', '#a81e43', '#ffffff', 24, 999 ),
		);
	}

	/** Background, text and main colour of the website, from Global styles. */
	private static function site_colors() {
		$out = array( 'bg' => '#ffffff', 'text' => '#15171c', 'accent' => '#15171c', 'on' => '#ffffff' );
		if ( class_exists( 'SNN_Global_Styles' ) ) {
			$colors = array();
			foreach ( (array) ( SNN_Global_Styles::get_values()['colors'] ?? array() ) as $c ) {
				$colors[ $c['slug'] ?? '' ] = self::hex( $c['color'] ?? '', '' );
			}
			foreach ( array( 'accent' => array( 'primary', 'brand', 'accent', 'main', 'secondary' ), 'text' => array( 'text', 'contrast', 'ink', 'black' ), 'bg' => array( 'background', 'base', 'white' ) ) as $part => $names ) {
				foreach ( $names as $name ) {
					if ( ! empty( $colors[ $name ] ) ) {
						$out[ $part ] = $colors[ $name ];
						break;
					}
				}
			}
			if ( self::contrast( $out['bg'], $out['text'] ) < 4.5 ) {
				$out['text'] = self::contrast( $out['bg'], '#15171c' ) >= 4.5 ? '#15171c' : '#ffffff';
			}
			$out['on'] = self::contrast( $out['accent'], '#ffffff' ) >= self::contrast( $out['accent'], '#15171c' ) ? '#ffffff' : '#15171c';
			// A main colour in the middle fits neither white nor dark text: it gets a little darker for the button.
			for ( $i = 0; $i < 12 && self::contrast( $out['accent'], $out['on'] ) < 4.6; $i++ ) {
				$out['on']     = '#ffffff';
				$out['accent'] = vsprintf( '#%02x%02x%02x', array_map( fn( $c ) => (int) round( hexdec( $c ) * 0.95 ), str_split( substr( $out['accent'], 1 ), 2 ) ) );
			}
		}
		return $out;
	}

	/** How well two colours can be told apart: 1 to 21. Text needs 4.5. */
	public static function contrast( $a, $b ) {
		$light = function ( $hex ) {
			$sum = 0;
			foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $part ) {
				$c    = hexdec( substr( ltrim( $hex, '#' ), 2 * $i, 2 ) ) / 255;
				$sum += $part * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
			}
			return $sum;
		};
		$x = array( $light( $a ), $light( $b ) );
		return ( max( $x ) + 0.05 ) / ( min( $x ) + 0.05 );
	}

	public static function hex( $value, $default ) {
		$value = strtolower( trim( (string) $value ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m ) ) {
			$value = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $value ) ? $value : $default;
	}

	public static function defaults() {
		return array(
			'v'          => self::V,
			'on'         => false,
			'hide_users' => false, // no banner for logged-in people
			'still'      => false, // no services for logged-in people
			'google'     => false,
			'clarity'    => false,
			'texts'      => array_fill_keys( self::TEXTS, '' ),
			'services'   => array(),
			'imprint'    => 0,
			'privacy'    => 0,
			'look'       => array( 'preset' => 'paper', 'layout' => 'box', 'side' => 'left', 'edge' => 'bottom', 'width' => 420, 'overlay' => false, 'icon' => true, 'link' => 'text' ) + self::presets()['paper']['values'],
			'css'        => '',
			'yes'        => 12, // months a yes is kept
			'no'         => 6,  // months a no is kept
			'rev'        => 0,  // counts up when everybody is asked again
			'count'      => true,
			'check'      => true,
			'mail'       => false,
		);
	}

	/** The settings, in the shape above. */
	public static function get() {
		$saved = get_option( SNN_OPTIONS );
		$saved = is_array( $saved ) ? $saved : array();
		$saved = ( $saved['v'] ?? 0 ) >= self::V ? $saved : self::from_first( $saved );
		$out   = $saved + self::defaults();
		foreach ( array( 'texts', 'look' ) as $part ) {
			$out[ $part ] = (array) $out[ $part ] + self::defaults()[ $part ];
		}
		return $out;
	}

	/** The settings of the first version in the new shape. */
	public static function from_first( array $old ) {
		if ( ! $old ) {
			return array();
		}
		$o  = fn( $name, $default = '' ) => $old[ 'snn_cookie_settings_' . $name ] ?? $default;
		$is = fn( $name ) => 'yes' === $o( $name );
		// Only texts that differ from the old defaults: those now follow the language of the page.
		$text = function ( $name, array $defaults ) use ( $o ) {
			$value = trim( (string) $o( $name ) );
			return in_array( trim( wp_strip_all_tags( $value ) ), $defaults, true ) ? '' : $value;
		};
		$legal = trim( (string) $o( 'additional_description' ) );
		$new   = array(
			'v'          => 1,
			'on'         => $is( 'enable_cookie_banner' ),
			'hide_users' => $is( 'disable_for_logged_in' ),
			'still'      => $is( 'disable_scripts_for_logged_in' ),
			'google'     => $is( 'enable_ga_consent' ),
			'clarity'    => $is( 'enable_clarity_consent' ),
			'texts'      => array(
				'title'  => $text( 'preferences_title', array( 'Cookie Preferences', 'Cookie-Einstellungen' ) ),
				'text'   => $text( 'banner_description', array( 'This website uses cookies for analytics and functionality.' ) ),
				'accept' => $text( 'accept_button', array( 'Accept', 'Accept all', 'Akzeptieren', 'Alle akzeptieren' ) ),
				'deny'   => $text( 'deny_button', array( 'Deny', 'Ablehnen' ) ),
				'choose' => $text( 'preferences_button', array( 'Preferences', 'Einstellungen' ) ),
				'save'   => $text( 'save_button', array( 'Save my choice' ) ),
				'link'   => $text( 'link_text', array( 'Cookie settings' ) ),
				'cover'  => $text( 'iframe_block_text', array( 'Please accept cookies to see the contents of this iframe.' ) ),
				'legal'  => $is( 'enable_legal_text' ) && false === strpos( $legal, 'href="#"' ) ? $legal : '',
			),
			'services'   => array(),
			'css'        => (string) $o( 'custom_css' ),
		);
		foreach ( (array) $o( 'services', array() ) as $row ) {
			if ( ! is_array( $row ) || '' === trim( $row['script'] ?? '' ) ) {
				continue;
			}
			$kind              = self::kind( $row );
			$new['services'][] = array( 'id' => self::first_key( $kind, $row['script'] ), 'kind' => $kind, 'name' => (string) ( $row['name'] ?? '' ), 'text' => (string) ( $row['description'] ?? '' ), 'code' => $row['script'], 'pos' => $row['position'] ?? 'body_bottom' );
		}
		foreach ( (array) $o( 'blocked_scripts', array() ) as $row ) {
			$row = is_array( $row ) ? $row : array( 'url' => $row );
			if ( empty( $row['url'] ) ) {
				continue;
			}
			$kind              = self::kind( $row );
			$new['services'][] = array( 'id' => self::first_key( $kind, $row['url'] ), 'kind' => $kind, 'name' => ! empty( $row['name'] ) ? $row['name'] : (string) wp_parse_url( $row['url'], PHP_URL_HOST ), 'text' => (string) ( $row['description'] ?? '' ), 'urls' => array( $row['url'] ) );
		}
		if ( '' !== (string) $o( 'banner_bg_color' ) ) {
			$n           = fn( $name, $default ) => '' === (string) $o( $name ) ? $default : (float) $o( $name );
			$layout      = isset( self::layouts()[ $o( 'layout' ) ] ) ? $o( 'layout' ) : 'box';
			$new['look'] = array(
				'preset'        => 'custom',
				'layout'        => $layout,
				'side'          => $o( 'banner_position', 'left' ) ?: 'left',
				'edge'          => $o( 'banner_vertical_position', 'bottom' ) ?: 'bottom',
				'width'         => (int) $n( 'banner_width', 420 ),
				'overlay'       => $is( 'enable_overlay' ),
				'bg'            => self::hex( $o( 'banner_bg_color' ), '#ffffff' ),
				'text'          => self::hex( $o( 'banner_text_color' ), '#15171c' ),
				'accent'        => self::hex( $o( 'button_bg_color' ), '#15171c' ),
				'on'            => self::hex( $o( 'button_text_color' ), '#ffffff' ),
				'radius'        => (int) $n( 'banner_border_radius', 0 ),
				'button_radius' => (int) $n( 'button_border_radius', 0 ),
				'shadow'        => $n( 'banner_shadow_spread', 10 ) > 0 ? 'soft' : 'none',
				'opacity'       => $n( 'banner_bg_opacity', 1 ),
				'blur'          => (int) $n( 'banner_blur', 0 ),
				'link'          => $is( 'show_link' ) ? 'text' : 'none',
			);
		} else {
			$new['look'] = array( 'link' => $is( 'show_link' ) ? 'text' : 'none' );
		}
		return $new;
	}

	/** The key of the first version: made from what runs and its kind. */
	private static function first_key( $kind, $what ) {
		return substr( md5( $kind . '|' . trim( $what ) ), 0, 10 );
	}

	/** The kind of a service of the first version: the saved one, or a guess from name and code. */
	public static function kind( $row ) {
		$row = (array) $row;
		if ( isset( self::kinds()[ $row['kind'] ?? '' ] ) ) {
			return $row['kind'];
		}
		if ( 'yes' === ( $row['mandatory'] ?? '' ) ) {
			return 'necessary';
		}
		$text = strtolower( ( $row['script'] ?? '' ) . ' ' . ( $row['url'] ?? '' ) . ' ' . ( $row['name'] ?? '' ) );
		if ( preg_match( '/fbq|facebook|connect\.|doubleclick|googlead|google ads|adservice|["\'=]aw-|tiktok|linkedin|snap\.licdn|pinterest|bat\.bing|hubspot|marketing|advert/', $text ) ) {
			return 'marketing';
		}
		if ( preg_match( '/googletagmanager|google-analytics|gtag|analytics|clarity|matomo|piwik|hotjar|plausible|statisti/', $text ) ) {
			return 'statistics';
		}
		return 'functional';
	}

	/** Cleans what the settings page sends. Administrators only: code and CSS are kept as they are. */
	public static function clean( array $in, array $now ) {
		$d   = self::defaults();
		$out = array( 'v' => self::V, 'rev' => (int) $now['rev'] );
		foreach ( array( 'on', 'hide_users', 'still', 'google', 'clarity', 'count', 'check', 'mail' ) as $flag ) {
			$out[ $flag ] = rest_sanitize_boolean( $in[ $flag ] ?? $now[ $flag ] );
		}
		$texts = (array) ( $in['texts'] ?? $now['texts'] );
		foreach ( self::TEXTS as $name ) {
			$value                 = (string) ( $texts[ $name ] ?? '' );
			$out['texts'][ $name ] = trim( in_array( $name, array( 'text', 'legal' ), true ) ? wp_kses_post( $value ) : sanitize_text_field( $value ) );
		}
		foreach ( array( 'imprint', 'privacy' ) as $page ) {
			$out[ $page ] = max( -1, (int) ( $in[ $page ] ?? $now[ $page ] ) );
		}
		foreach ( array( 'yes', 'no' ) as $answer ) {
			$out[ $answer ] = min( 24, max( 1, (int) ( $in[ $answer ] ?? $now[ $answer ] ) ) );
		}
		$out['css']  = trim( str_replace( '</', '<\\/', (string) ( $in['css'] ?? $now['css'] ) ) );
		$look        = (array) ( $in['look'] ?? array() ) + $now['look'];
		$pick        = fn( $name, array $of ) => in_array( $look[ $name ], $of, true ) ? $look[ $name ] : $d['look'][ $name ];
		$out['look'] = array(
			'preset'        => $pick( 'preset', array_merge( array( 'custom' ), array_keys( self::presets() ) ) ),
			'layout'        => $pick( 'layout', array_keys( self::layouts() ) ),
			'side'          => $pick( 'side', array( 'left', 'middle', 'right' ) ),
			'edge'          => $pick( 'edge', array( 'bottom', 'middle', 'top' ) ),
			'shadow'        => $pick( 'shadow', array( 'none', 'soft', 'strong' ) ),
			'link'          => $pick( 'link', array( 'none', 'text', 'icon', 'text-right', 'icon-right' ) ),
			'width'         => min( 1400, max( 280, (int) $look['width'] ) ),
			'radius'        => min( 60, max( 0, (int) $look['radius'] ) ),
			'button_radius' => min( 999, max( 0, (int) $look['button_radius'] ) ),
			'opacity'       => min( 1, max( 0.6, (float) $look['opacity'] ) ),
			'blur'          => min( 60, max( 0, (int) $look['blur'] ) ),
			'border'        => rest_sanitize_boolean( $look['border'] ),
			'overlay'       => rest_sanitize_boolean( $look['overlay'] ),
			'icon'          => rest_sanitize_boolean( $look['icon'] ),
		);
		foreach ( array( 'bg', 'text', 'accent', 'on' ) as $color ) {
			$out['look'][ $color ] = self::hex( $look[ $color ], $d['look'][ $color ] );
		}
		$before = array_column( $now['services'], null, 'id' );
		$ids    = array();
		foreach ( array_slice( (array) ( $in['services'] ?? $now['services'] ), 0, 100 ) as $row ) {
			$service = self::clean_service( (array) $row, $before );
			if ( $service && ! isset( $ids[ $service['id'] ] ) ) {
				$ids[ $service['id'] ] = 1;
				$out['services'][]     = $service;
			}
		}
		$out['services'] = $out['services'] ?? array();
		return $out;
	}

	private static function clean_service( array $row, array $before ) {
		$ready = SNN_Cookie_Services::get( $row['ready'] ?? '' );
		$s     = array(
			'id'    => preg_match( '/^[a-f0-9]{10}$/', (string) ( $row['id'] ?? '' ) ) ? $row['id'] : '',
			'ready' => $ready ? $row['ready'] : '',
			'kind'  => isset( self::kinds()[ $row['kind'] ?? '' ] ) ? $row['kind'] : ( $ready['kind'] ?? 'functional' ),
			'pos'   => in_array( $row['pos'] ?? '', array( 'head', 'body_top', 'body_bottom' ), true ) ? $row['pos'] : ( $ready['pos'] ?? 'head' ),
			'code'  => $ready && ! empty( $ready['code'] ) ? '' : trim( (string) ( $row['code'] ?? '' ) ),
			'urls'  => array(),
			'ref'   => array(),
		);
		foreach ( array( 'name', 'text', 'provider', 'country', 'storage' ) as $field ) {
			$value = sanitize_text_field( (string) ( $row[ $field ] ?? '' ) );
			// The same as the ready text: not stored, so it follows the language and later corrections.
			$s[ $field ] = $ready && $value === (string) $ready[ $field ] ? '' : $value;
		}
		$policy      = esc_url_raw( (string) ( $row['policy'] ?? '' ), array( 'https', 'http' ) );
		$s['policy'] = $ready && $policy === $ready['policy'] ? '' : $policy;
		foreach ( (array) ( $ready['fields'] ?? array() ) as $field ) {
			$value                    = trim( sanitize_text_field( (string) ( $row['ref'][ $field['id'] ] ?? '' ) ) );
			$s['ref'][ $field['id'] ] = preg_match( '~^(?:' . $field['match'] . ')$~i', $value ) ? $value : '';
		}
		foreach ( (array) ( $row['urls'] ?? array() ) as $url ) {
			$url = trim( (string) $url );
			$url = preg_match( '#^(https?:)?//#i', $url ) ? $url : ( preg_match( '#^[a-z0-9.-]+\.[a-z]{2,}(/|$)#i', $url ) ? 'https://' . $url : '' );
			$url = '' === $url ? '' : esc_url_raw( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url );
			if ( '' !== $url && ! in_array( $url, $ready['urls'] ?? array(), true ) ) {
				$s['urls'][] = $url;
			}
		}
		$s['urls'] = array_values( array_unique( $s['urls'] ) );
		if ( ! $ready && '' === $s['name'] ) {
			$s['name'] = $s['urls'] ? (string) wp_parse_url( $s['urls'][0], PHP_URL_HOST ) : '';
		}
		if ( '' === $s['name'] && ! $ready ) {
			return null;
		}
		// Another kind, other code or another account is something else to agree to: visitors are asked about it again.
		$old = $before[ $s['id'] ] ?? null;
		if ( '' === $s['id'] || ( $old && ( $old['kind'] !== $s['kind'] || trim( $old['code'] ?? '' ) !== $s['code'] || ( $old['ref'] ?? array() ) != $s['ref'] ) ) ) { // phpcs:ignore Universal.Operators.StrictComparisons
			$s['id'] = substr( md5( wp_generate_uuid4() ), 0, 10 );
		}
		return $s;
	}

	public static function save( array $in ) {
		$new = self::clean( $in, self::raw() );
		update_option( SNN_OPTIONS, $new );
		self::remember( $new );
		SNN_Cookie_Scan::plan();
		return $new;
	}

	/** As saved, not translated. */
	public static function raw() {
		$translate = class_exists( 'SNN_TR_Front' ) ? has_filter( 'option_' . SNN_OPTIONS, array( 'SNN_TR_Front', 'cookie_banner' ) ) : false;
		if ( false !== $translate ) {
			remove_filter( 'option_' . SNN_OPTIONS, array( 'SNN_TR_Front', 'cookie_banner' ), $translate );
		}
		$out = self::get();
		if ( false !== $translate ) {
			add_filter( 'option_' . SNN_OPTIONS, array( 'SNN_TR_Front', 'cookie_banner' ), $translate );
		}
		return $out;
	}

	/** Everybody is asked again, whatever they chose. */
	public static function ask_again() {
		$now = self::raw();
		update_option( SNN_OPTIONS, array( 'rev' => $now['rev'] + 1, 'v' => self::V ) + self::clean( $now, $now ) );
	}

	/* What visitors saw: kept when something they see changes. No visitor is in it. */

	private static function remember( array $s ) {
		$shown = array(
			'on'       => $s['on'],
			'text'     => wp_strip_all_tags( SNN_Cookie_Consent::first_text( $s ) ),
			'layout'   => $s['look']['layout'],
			'services' => array_map( fn( $r ) => array( 'name' => $r['name'], 'kind' => $r['kind'], 'provider' => $r['provider'], 'text' => $r['text'] ), array_map( array( 'SNN_Cookie_Services', 'full' ), $s['services'] ) ),
		);
		$list  = (array) get_option( self::HISTORY, array() );
		$last  = $list[0] ?? array();
		unset( $last['time'] );
		if ( $last !== $shown ) {
			array_unshift( $list, array( 'time' => time() ) + $shown );
			update_option( self::HISTORY, array_slice( $list, 0, 60 ), false );
		}
	}
}

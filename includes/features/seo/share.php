<?php
/**
 * Share pictures drawn from the title, the site's name, its logo and a colour, for pages without a picture of their own.
 * Drawn once with GD and kept in uploads/snn-share; the font (Inter, OFL) is in assets/font.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Share {

	const WIDTH  = 1200;
	const HEIGHT = 630;
	const LOOK   = 1; // Higher when the drawing changes: all are drawn again.

	public static function init() {
		add_action( 'snn_seo_daily', array( __CLASS__, 'tidy' ), 20 );
	}

	public static function possible() {
		return function_exists( 'imagettftext' ) && function_exists( 'imagepng' );
	}

	/** The colour of the settings, or the palette's primary. */
	public static function color() {
		$own = SNN_SEO_Settings::get( 'share_color' );
		if ( '' !== $own ) {
			return $own;
		}
		$styles = get_option( 'snn_global_styles' );
		foreach ( is_array( $styles['colors'] ?? null ) ? $styles['colors'] : array() as $c ) {
			if ( 'primary' === ( $c['slug'] ?? '' ) && sanitize_hex_color( $c['color'] ?? '' ) ) {
				return $c['color'];
			}
		}
		return '#1f2330';
	}

	/** The font knows Latin, Greek and Cyrillic letters. Any other writing would be boxes. */
	public static function writable( $text ) {
		return '' !== $text && ! preg_match( '/[^\p{Latin}\p{Greek}\p{Cyrillic}\p{N}\p{P}\p{Zs}€$£+=<>|°®©™×]/u', $text );
	}

	/** The picture of a page as array( url, width, height, alt ), or null. */
	public static function image( array $p ) {
		if ( ! SNN_SEO_Settings::get( 'share_auto' ) || ! self::possible() || in_array( $p['kind'], array( '', '404', 'search' ), true ) ) {
			return null;
		}
		$object = $p['object'];
		$title  = $object instanceof WP_Post ? get_the_title( $object ) : ( $object instanceof WP_Term ? $object->name : ( $object instanceof WP_User ? $object->display_name : ( 'home' === $p['kind'] ? get_bloginfo( 'description' ) : $p['title'] ) ) );
		$url    = self::file( SNN_SEO_Text::plain( '' !== $title ? $title : get_bloginfo( 'name' ) ) );
		return '' === $url ? null : array( 'url' => $url, 'width' => self::WIDTH, 'height' => self::HEIGHT, 'alt' => SNN_SEO_Text::plain( $title ) );
	}

	/** The address of the picture for a text; drawn when it is not there yet. '' when it cannot be drawn. */
	public static function file( $title, $color = '' ) {
		$site  = SNN_SEO_Text::plain( get_bloginfo( 'name' ) );
		$color = '' !== $color ? $color : self::color();
		$logo  = (int) SNN_SEO_Settings::get( 'business' )['logo'];
		if ( ! self::writable( $title ) || ! self::writable( $site ) ) {
			return '';
		}
		$dir  = wp_upload_dir( null, false );
		$name = md5( implode( '|', array( self::LOOK, $title, $site, $color, $logo ) ) ) . '.png';
		$path = $dir['basedir'] . '/snn-share/' . $name;
		if ( ! file_exists( $path ) ) {
			if ( ! wp_mkdir_p( dirname( $path ) ) || ! self::draw( $path, $title, $site, $color, $logo ) ) {
				return '';
			}
		} elseif ( filemtime( $path ) < time() - WEEK_IN_SECONDS ) {
			touch( $path ); // Still in use: tidy() keeps it.
		}
		return set_url_scheme( $dir['baseurl'] . '/snn-share/' . $name );
	}

	private static function rgb( $hex ) {
		$hex = ltrim( $hex, '#' );
		$hex = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
		return array_map( 'hexdec', str_split( substr( $hex, 0, 6 ), 2 ) );
	}

	/** Lines of a text that fit into a width. */
	private static function wrap( $text, $size, $font, $width ) {
		$lines = array();
		$line  = '';
		foreach ( preg_split( '/\s+/u', $text ) as $word ) {
			$next = '' === $line ? $word : $line . ' ' . $word;
			$box  = imagettfbbox( $size, 0, $font, $next );
			if ( '' !== $line && $box[2] - $box[0] > $width ) {
				$lines[] = $line;
				$line    = $word;
			} else {
				$line = $next;
			}
		}
		$lines[] = $line;
		return $lines;
	}

	private static function draw( $path, $title, $site, $color, $logo ) {
		$font  = __DIR__ . '/assets/font/Inter-Bold.otf';
		$im    = imagecreatetruecolor( self::WIDTH, self::HEIGHT );
		$rgb   = self::rgb( $color );
		$light = ( $rgb[0] * 299 + $rgb[1] * 587 + $rgb[2] * 114 ) / 1000 > 150;
		$ink   = $light ? array( 20, 20, 24 ) : array( 255, 255, 255 );
		imagefill( $im, 0, 0, imagecolorallocate( $im, ...$rgb ) );
		$text = imagecolorallocate( $im, ...$ink );
		$soft = imagecolorallocatealpha( $im, $ink[0], $ink[1], $ink[2], 35 );
		foreach ( array( 58, 50, 42, 34 ) as $size ) {
			$lines = self::wrap( $title, $size, $font, 1020 );
			$wide  = max( array_map( function ( $l ) use ( $size, $font ) {
				$box = imagettfbbox( $size, 0, $font, $l );
				return $box[2] - $box[0];
			}, $lines ) );
			if ( count( $lines ) * $size * 1.62 <= 330 && $wide <= 1040 ) {
				break;
			}
		}
		$most = (int) floor( 330 / ( $size * 1.62 ) );
		if ( count( $lines ) > $most ) {
			$lines             = array_slice( $lines, 0, $most );
			$lines[ $most - 1 ] = rtrim( $lines[ $most - 1 ], ' ,.;:' ) . '…';
		}
		$y = 90 + $size * 1.33;
		foreach ( $lines as $line ) {
			imagettftext( $im, $size, 0, 86, (int) $y, $text, $font, $line );
			$y += $size * 1.62;
		}
		$x    = 90;
		$file = $logo ? get_attached_file( $logo ) : '';
		$pic  = $file && file_exists( $file ) && filesize( $file ) < 8 * MB_IN_BYTES && 'image/svg+xml' !== get_post_mime_type( $logo ) ? @imagecreatefromstring( (string) file_get_contents( $file ) ) : false; // phpcs:ignore
		if ( $pic ) {
			$scale = min( 64 / imagesy( $pic ), 260 / imagesx( $pic ) );
			$w     = max( 1, (int) ( imagesx( $pic ) * $scale ) );
			$h     = max( 1, (int) ( imagesy( $pic ) * $scale ) );
			imagecopyresampled( $im, $pic, $x, 540 - (int) ( $h / 2 ), 0, 0, $w, $h, imagesx( $pic ), imagesy( $pic ) );
			$x += $w + 24;
		}
		imagettftext( $im, 24, 0, $x, 550, $soft, $font, SNN_SEO_Text::cut( $site, 46 ) );
		$tmp = $path . '.' . wp_rand() . '.tmp'; // Two visitors at once: each writes its own file.
		$ok  = imagepng( $im, $tmp, 7 ) && rename( $tmp, $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $ok;
	}

	/** Pictures nobody asked for in 60 days are removed; they are drawn again when needed. */
	public static function tidy() {
		$dir = wp_upload_dir( null, false )['basedir'] . '/snn-share';
		foreach ( is_dir( $dir ) ? (array) glob( $dir . '/*.png' ) : array() as $file ) {
			if ( filemtime( $file ) < time() - 60 * DAY_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}
}

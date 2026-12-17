<?php
/**
 * Background video: a file from this site (or any https address) playing without sound behind a Section, Container or Div.
 * The element is the block's last child, taken out of the layout, so first-child and odd/even states still match the
 * content. front/background-video.js loads the file once the block is near the screen. A visitor who asks for less motion,
 * or a phone when that is switched off, sees the poster image.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Background_Video {

	const STYLE = 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:-2;pointer-events:none;border-radius:inherit;margin:0';

	/** An address a video or poster may have, with its dynamic tags filled in. '' for anything else. */
	private static function address( $value, array $dyn ) {
		$v = trim( SNN_Dynamic_Data::render( (string) $value, $dyn, 'plain' ) );
		$v = preg_match( '/^url\(\s*["\']?([^"\'()\s]+)["\']?\s*\)$/', $v, $m ) ? $m[1] : $v;
		return preg_match( '#^(https?://|/)[^\s"\'<>]+$#', $v ) ? esc_url( $v, array( 'http', 'https' ) ) : '';
	}

	public static function html( array $a, array $dyn ) {
		$src = self::address( $a['backgroundVideo'] ?? '', $dyn );
		if ( '' === $src ) {
			return '';
		}
		$file = 'includes/block/front/background-video.js';
		wp_enqueue_script( 'snn-background-video', SNN_URL . $file, array(), SNN_Block_Tools::version( $file ), true );
		$poster = self::address( $a['backgroundVideoPoster'] ?? '', $dyn );
		$off    = '0' === ( $a['backgroundVideoMobile'] ?? '' ) ? ' data-max="' . (int) SNN_Global_Styles::breakpoints()['mobile'] . '"' : '';
		return '<video class="snn-bg-video" data-src="' . $src . '"' . $off . ( '' !== $poster ? ' poster="' . $poster . '"' : '' ) . ' muted loop playsinline preload="none" disablepictureinpicture aria-hidden="true" tabindex="-1" style="' . self::STYLE . '"></video>';
	}
}

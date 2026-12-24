<?php
/**
 * Preview pictures for blocked videos. The server fetches the picture once and keeps it in uploads/snn-covers, so the
 * visitor's browser never asks YouTube or Vimeo for it. Until it is there, the cover is a plain dark field.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Cookie_Covers {

	const HOOK = 'snn_cookie_cover';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'fetch' ) );
	}

	/** The video of a frame: "yt-…" or "vimeo-…", or ''. */
	public static function video( $src ) {
		if ( preg_match( '~youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~', (string) $src, $m ) ) {
			return 'yt-' . $m[1];
		}
		return preg_match( '~player\.vimeo\.com/video/(\d{5,12})~', (string) $src, $m ) ? 'vimeo-' . $m[1] : '';
	}

	private static function folder() {
		$up = wp_upload_dir( null, false );
		return array( $up['basedir'] . '/snn-covers/', set_url_scheme( $up['baseurl'] ) . '/snn-covers/' );
	}

	/** The address of the stored picture, or ''. A missing one is fetched in the background, at most once a day. */
	public static function url( $src ) {
		$video = self::video( $src );
		if ( '' === $video ) {
			return '';
		}
		list( $dir, $url ) = self::folder();
		if ( file_exists( $dir . $video . '.jpg' ) ) {
			return $url . $video . '.jpg';
		}
		if ( ! get_transient( 'snn_cover_' . $video ) ) {
			set_transient( 'snn_cover_' . $video, 1, DAY_IN_SECONDS );
			wp_schedule_single_event( time(), self::HOOK, array( $video ) );
		}
		return '';
	}

	public static function fetch( $video ) {
		list( $service, $id ) = array_pad( explode( '-', (string) $video, 2 ), 2, '' );
		if ( 'yt' === $service && preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ) {
			$tries = array( "https://i.ytimg.com/vi/$id/maxresdefault.jpg", "https://i.ytimg.com/vi/$id/hqdefault.jpg" );
		} elseif ( 'vimeo' === $service && ctype_digit( $id ) ) {
			$data  = json_decode( wp_remote_retrieve_body( wp_safe_remote_get( 'https://vimeo.com/api/oembed.json?width=1280&url=' . rawurlencode( 'https://vimeo.com/' . $id ) ) ), true );
			$tries = array_filter( array( $data['thumbnail_url'] ?? '' ), fn( $u ) => 0 === strpos( $u, 'https://i.vimeocdn.com/' ) );
		} else {
			return false;
		}
		foreach ( $tries as $address ) {
			$answer = wp_safe_remote_get( $address, array( 'timeout' => 10, 'limit_response_size' => 3 * MB_IN_BYTES ) );
			$body   = 200 === wp_remote_retrieve_response_code( $answer ) ? wp_remote_retrieve_body( $answer ) : '';
			$size   = '' !== $body ? @getimagesizefromstring( $body ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( ! $size || $size[0] < 200 || ! in_array( $size['mime'], array( 'image/jpeg', 'image/webp', 'image/png' ), true ) ) {
				continue;
			}
			$dir = self::folder()[0];
			wp_mkdir_p( $dir );
			require_once ABSPATH . 'wp-admin/includes/file.php'; // wp_tempnam() is not there in wp-cron.
			$raw = wp_tempnam( $video );
			file_put_contents( $raw, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$image = wp_get_image_editor( $raw );
			$done  = false;
			if ( ! is_wp_error( $image ) ) {
				$image->resize( 1280, 720, false );
				$done = ! is_wp_error( $image->save( $dir . $video . '.jpg', 'image/jpeg' ) );
			}
			wp_delete_file( $raw );
			return $done;
		}
		return false;
	}
}

SNN_Cookie_Covers::init();

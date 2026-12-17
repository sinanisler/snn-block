<?php
/**
 * Dark mode on the front end: the visitor's choice is put on the html element before the page draws, so it never flashes,
 * and the switch script (front/theme-mode.js) is loaded. The colours are in SNN_Global_Styles::dark_css().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Theme_Mode {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function mode() {
		$stored = get_option( SNN_Global_Styles::OPTION, array() );
		$mode   = is_array( $stored ) ? ( $stored['dark_mode'] ?? 'off' ) : 'off';
		return in_array( $mode, array( 'auto', 'button' ), true ) ? $mode : 'off';
	}

	public static function head() {
		$mode = self::mode();
		if ( 'off' !== $mode ) {
			echo '<script>(function(r){r.dataset.snnThemeMode="' . esc_js( $mode ) . '";try{var t=localStorage.getItem("snn-theme");if(t==="dark"||t==="light")r.dataset.snnTheme=t}catch(e){}})(document.documentElement)</script>' . "\n";
		}
	}

	public static function enqueue() {
		if ( 'off' !== self::mode() ) {
			$file = 'includes/block/front/theme-mode.js';
			wp_enqueue_script( 'snn-theme-mode', SNN_URL . $file, array(), SNN_Block_Tools::version( $file ), true );
		}
	}
}

SNN_Theme_Mode::init();

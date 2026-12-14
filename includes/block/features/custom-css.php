<?php
/**
 * Custom CSS beyond one block: the page's CSS and the site's global CSS, both edited in the code drawer
 * (editor/css-drawer.js) next to the block's own CSS.
 *
 * - Page CSS: post meta _snn_page_css (the same value the page code of the AI abilities writes, printed by
 *   snn_page_code_print_head() in includes/ai/blocks/page-code.php). Registered here for the REST API, so the editor
 *   edits it as post meta and saves it with the post. Only users who can edit the post can read or write it.
 * - Global CSS: option snn_global_css, a site setting in the REST API (the editor edits the core root/site entity and
 *   saves it with the post's Save, as the global classes do). Printed after the design stylesheet (snn-global) on the
 *   front end and in the editor canvas.
 *
 * Both are cleaned as a block's custom CSS is (SNN_Style::clean_css()): no style or script markup, no imports,
 * CSS_MAX characters at most. No %root% here: the rules are written as they are.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Custom_Css {

	const OPTION   = 'snn_global_css';
	const PAGE_KEY = '_snn_page_css';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_setting' ) );
		// After the design stylesheet (priority 1 in global-styles.php), so its rules win on equal specificity.
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue' ), 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 2 );
	}

	public static function register() {
		self::register_setting();
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'names' ) as $type ) {
			register_post_meta(
				$type,
				self::PAGE_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					// Revisions and autosaves keep the page CSS with the content.
					'revisions_enabled' => post_type_supports( $type, 'revisions' ),
					'sanitize_callback' => array( __CLASS__, 'clean' ),
					'auth_callback'     => function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	}

	public static function register_setting() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		register_setting(
			'snn',
			self::OPTION,
			array(
				'type'              => 'string',
				'label'             => __( 'Global CSS', 'snn' ),
				'description'       => __( 'CSS for every page of the site (SNN Block theme).', 'snn' ),
				'default'           => '',
				'sanitize_callback' => array( __CLASS__, 'clean' ),
				'show_in_rest'      => true,
			)
		);
	}

	/** The same cleaning as a block's custom CSS. */
	public static function clean( $value ) {
		return SNN_Style::clean_css( is_string( $value ) ? $value : '' );
	}

	public static function enqueue() {
		if ( wp_style_is( 'snn-global-css', 'enqueued' ) ) {
			return;
		}
		$css = self::clean( (string) get_option( self::OPTION, '' ) );
		if ( '' === $css ) {
			return;
		}
		wp_register_style( 'snn-global-css', false, array( 'snn-global' ), null );
		wp_add_inline_style( 'snn-global-css', $css );
		wp_enqueue_style( 'snn-global-css' );
	}
}

SNN_Custom_Css::init();

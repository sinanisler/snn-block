<?php
/** No emoji script: browsers draw emojis themselves. The switch is on SNN Settings → Security Settings (security-page.php). */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Function to disable emoji support on the front-end if the setting is enabled
function snn_maybe_disable_wp_emojicons() {
    if ( snn_security_on( 'disable_wp_emojicons' ) ) {
        // Front-end removal
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('wp_print_styles', 'print_emoji_styles');

        // Feeds
        remove_filter('the_content_feed', 'wp_staticize_emoji');
        remove_filter('comment_text_rss', 'wp_staticize_emoji');

        // Emails
        remove_filter('wp_mail', 'wp_staticize_emoji_for_email');

        // Embeds
        remove_action('embed_head', 'print_emoji_detection_script');
        remove_action('embed_print_styles', 'print_emoji_styles');

        // TinyMCE editor: Remove the emoji plugin
        add_filter('tiny_mce_plugins', 'snn_disable_emojicons_tinymce');
    }
}
add_action('init', 'snn_maybe_disable_wp_emojicons');

// Function to disable emoji support in the admin area if the setting is enabled
function snn_disable_wp_emojicons_admin() {
    if ( snn_security_on( 'disable_wp_emojicons' ) ) {
        remove_action('admin_print_scripts', 'print_emoji_detection_script');
        remove_action('admin_print_styles', 'print_emoji_styles');
    }
}
add_action('admin_init', 'snn_disable_wp_emojicons_admin');

// Filter function to remove the emoji plugin from TinyMCE
function snn_disable_emojicons_tinymce($plugins) {
    if ( is_array($plugins) ) {
        return array_diff($plugins, array('wpemoji'));
    }
    return array();
}

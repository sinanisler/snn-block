<?php

function snn_add_menu_page() {
    $dynamic_title = get_option('snn_menu_title', __('SNN Settings', 'snn'));

    add_menu_page(
        $dynamic_title,
        $dynamic_title,
        'manage_options',
        'snn-settings',
        'snn_settings_page_callback',
        '',
        99
    );
}
add_action('admin_menu', 'snn_add_menu_page');

/** The page itself: settings/transfer.php. */
function snn_settings_page_callback() {
    SNN_Settings_Start::page();
}

function snn_register_settings() {
    register_setting('snn_settings_group', 'snn_disabled_features', array(
        'type'              => 'array',
        'sanitize_callback' => 'snn_sanitize_disabled_features',
        'default'           => array(),
    ));
}
add_action('admin_init', 'snn_register_settings');

function mytheme_customize_register( $wp_customize ) {
    $wp_customize->add_setting( 'footer_custom_css', array(
        'default'           => '',
        'sanitize_callback' => 'wp_kses_post',
    ) );

    $wp_customize->add_control( 'footer_custom_css', array(
        'label'       => ' ',
        'section'     => 'custom_css', 
        'settings'    => 'footer_custom_css',
        'type'        => 'checkbox',
        'description' => ' ',
    ) );
}
add_action( 'customize_register', 'mytheme_customize_register' );

?>

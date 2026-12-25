<?php
/**
 * Two helpers for the top bar on the website: a button (and Ctrl+I) that hides the bar, and the whole admin menu as a
 * drop-down for administrators. Switches: Admin Design, Menu, Top bar.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add toggle button to admin bar on frontend.
 */
add_action('admin_bar_menu', function($wp_admin_bar) {
    $options = SNN_Admin_Design::get('bar');
    if (!$options['toggle']) {
        return;
    }

    // Only add button on frontend for logged-in users
    if (!is_admin() && is_user_logged_in()) {
        $wp_admin_bar->add_node(array(
            'id'     => 'hide-admin-bar',
            'title'  => '<span style="font-family: dashicons" class="dashicons dashicons-arrow-up-alt2"></span> ',
            'href'   => '#',
            'parent' => 'top-secondary',
            'meta'   => array(
                'class' => 'hide-admin-bar',
                'title' => 'Toggle Admin Bar (Ctrl+I)',
            ),
        ));
    }
}, 999);

/**
 * Add admin bar toggle script to frontend footer.
 */
function snn_admin_bar_toggle_script() {
    $options = SNN_Admin_Design::get('bar');
    if (!$options['toggle']) {
        return;
    }

    if (!is_admin() && is_user_logged_in()) {
        ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
          const hideButton = document.querySelector('#wp-admin-bar-hide-admin-bar');
          const STORAGE_KEY = 'wp_admin_bar_hidden';

          // Function to toggle admin bar visibility
          function toggleAdminBar(hide) {
            const adminBar = document.querySelector('#wpadminbar');
            const html = document.documentElement;

            if (adminBar) {
              if (hide) {
                adminBar.style.display = 'none';
                html.style.setProperty('margin-top', '0px', 'important');
                html.style.setProperty('--wp-admin--admin-bar--height', '0px');
                localStorage.setItem(STORAGE_KEY, 'true');
              } else {
                adminBar.style.display = '';
                html.style.removeProperty('margin-top');
                html.style.removeProperty('--wp-admin--admin-bar--height');
                localStorage.setItem(STORAGE_KEY, 'false');
              }
            }
          }

          // Check localStorage on page load and apply saved state
          const isHidden = localStorage.getItem(STORAGE_KEY) === 'true';
          if (isHidden) {
            toggleAdminBar(true);
          }

          // Button click handler
          if (hideButton) {
            hideButton.addEventListener('click', function(e) {
              e.preventDefault();
              const currentlyHidden = localStorage.getItem(STORAGE_KEY) === 'true';
              toggleAdminBar(!currentlyHidden);
            });
          }

          // Ctrl+I keyboard shortcut
          document.addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 'i') {
              e.preventDefault();
              const currentlyHidden = localStorage.getItem(STORAGE_KEY) === 'true';
              toggleAdminBar(!currentlyHidden);
            }
          });
        });
        </script>
        <?php
    }
}
add_action('wp_footer', 'snn_admin_bar_toggle_script');

/**
 * Add mega menu CSS to frontend.
 */
function snn_admin_mega_menu_styles() {
    $options = SNN_Admin_Design::get('bar');
    if (!$options['mega']) {
        return;
    }
    if (!current_user_can('manage_options')) {
        return;
    }
    echo '<style>
    #wp-admin-bar-snn-admin-mega-menu li {line-height:1 !important; height:auto !important; }
    #wp-admin-bar-snn-admin-mega-menu li a{line-height:1 !important; height:18px !important; }
    </style>';
}
add_action('wp_head', 'snn_admin_mega_menu_styles');

/**
 * Build a clean menu data array from the global $menu and $submenu.
 */
function snn_build_admin_menu_data($menu, $submenu) {
    $menu_data = array();

    if (!is_array($menu)) return $menu_data;

    ksort($menu);

    foreach ($menu as $item) {
        // Skip separators
        if (empty($item[0]) || (isset($item[4]) && strpos($item[4], 'wp-menu-separator') !== false)) {
            continue;
        }

        // Skip if current user lacks the required capability
        if (isset($item[1]) && !current_user_can($item[1])) {
            continue;
        }

        $slug  = $item[2];
        $title = preg_replace('/<span[^>]*>.*?<\/span>/is', '', $item[0]);
        $title = wp_strip_all_tags($title);
        $title = trim($title);

        if (empty($title)) continue;

        // Resolve URL
        if (strpos($slug, 'http') === 0 || strpos($slug, '//') === 0) {
            $url = $slug;
        } elseif (strpos($slug, '.php') !== false) {
            $url = admin_url($slug);
        } else {
            $url = admin_url('admin.php?page=' . $slug);
        }

        $menu_item = array(
            'title'    => $title,
            'url'      => $url,
            'slug'     => $slug,
            'submenus' => array(),
        );

        // Collect submenus
        if (isset($submenu[$slug]) && is_array($submenu[$slug])) {
            foreach ($submenu[$slug] as $sub_item) {
                if (empty($sub_item[0])) continue;
                if (isset($sub_item[1]) && !current_user_can($sub_item[1])) continue;

                $sub_title = preg_replace('/<span[^>]*>.*?<\/span>/is', '', $sub_item[0]);
                $sub_title = wp_strip_all_tags($sub_title);
                $sub_title = trim($sub_title);

                if (empty($sub_title)) continue;

                $sub_slug = $sub_item[2];

                if (strpos($sub_slug, 'http') === 0 || strpos($sub_slug, '//') === 0) {
                    $sub_url = $sub_slug;
                } elseif (strpos($sub_slug, '.php') !== false) {
                    $sub_url = admin_url($sub_slug);
                } else {
                    $sub_url = admin_url('admin.php?page=' . $sub_slug);
                }

                $menu_item['submenus'][] = array(
                    'title' => $sub_title,
                    'url'   => $sub_url,
                );
            }
        }

        $menu_data[] = $menu_item;
    }

    return $menu_data;
}

/**
 * Persist admin menu structure to DB so it can be used on the frontend.
 */
add_action('admin_bar_menu', function($wp_admin_bar) {
    $options = SNN_Admin_Design::get('bar');
    if (!$options['mega']) {
        return;
    }
    if (!current_user_can('manage_options') || !is_admin()) {
        return;
    }
    global $menu, $submenu;
    $menu_data = snn_build_admin_menu_data($menu, $submenu);
    update_option('snn_admin_menu_structure', $menu_data, 'no');
}, 25);

/**
 * Add the mega menu node and populate all admin menu items on the frontend.
 */
add_action('admin_bar_menu', function($wp_admin_bar) {
    $options = SNN_Admin_Design::get('bar');
    if (!$options['mega']) {
        return;
    }
    if (!current_user_can('manage_options')) {
        return;
    }

    // Only show on frontend, not in wp-admin
    if (is_admin()) {
        return;
    }

    // Parent node — icon only, no label
    $wp_admin_bar->add_node(array(
        'id'    => 'snn-admin-mega-menu',
        'title' => '<span class="dashicons dashicons-menu" style="font-family:dashicons;font-size:25px;line-height:32px;vertical-align:top; color: #9ca2a7;"></span>',
        'href'  => admin_url(),
    ));

    // On frontend read stored data
    $menu_data = get_option('snn_admin_menu_structure', array());

    if (empty($menu_data)) return;

    // Add every top-level menu item as a child node
    foreach ($menu_data as $i => $item) {
        $node_id = 'snn-mega-' . $i;

        $wp_admin_bar->add_node(array(
            'id'     => $node_id,
            'parent' => 'snn-admin-mega-menu',
            'title'  => esc_html($item['title']),
            'href'   => esc_url($item['url']),
        ));

        // Add submenu items as grandchild nodes — WP renders these as a nested flyout
        foreach ($item['submenus'] as $j => $sub) {
            $wp_admin_bar->add_node(array(
                'id'     => $node_id . '-' . $j,
                'parent' => $node_id,
                'title'  => esc_html($sub['title']),
                'href'   => esc_url($sub['url']),
            ));
        }
    }
}, 35);

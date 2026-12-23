<?php
/**
 * SNN Settings → Search Logs: what visitors search for. No IP address and no browser is stored (owner, 24 Dec 2026).
 * The last searches are private posts, at most as many as the limit; how often a word was searched is kept with the word.
 */

// Add Search Logs submenu in admin
function snn_add_search_logs_page() {
    add_submenu_page(
        'snn-settings',
        __('Search Logs', 'snn'),
        __('Search Logs', 'snn'),
        'manage_options',
        'snn-search-logs',
        'snn_render_search_logs_page'
    );
}
add_action('admin_menu', 'snn_add_search_logs_page');

// Register the 'snn_search_logs' post type
function snn_register_search_logs_post_type() {
    register_post_type('snn_search_logs', array(
        'labels' => array(
            'name'          => 'Search Logs',
            'singular_name' => 'Search Log',
        ),
        'public'  => false,
        'show_ui' => false,
        'supports' => array('title'),
    ));
}
add_action('init', 'snn_register_search_logs_post_type');

// The taxonomy for the counts. The two for IP address and browser stay registered only to remove what older versions stored.
function snn_register_search_logs_taxonomies() {
    register_taxonomy('snn_ip_address', 'snn_search_logs', array(
        'labels' => array(
            'name'          => 'IP Addresses',
            'singular_name' => 'IP Address',
        ),
        'public'       => false,
        'hierarchical' => false,
        'show_ui'      => false,
    ));

    register_taxonomy('snn_user_agent', 'snn_search_logs', array(
        'labels' => array(
            'name'          => 'User Agents',
            'singular_name' => 'User Agent',
        ),
        'public'       => false,
        'hierarchical' => false,
        'show_ui'      => false,
    ));

    register_taxonomy('snn_search_count', 'snn_search_logs', array(
        'labels' => array(
            'name'          => 'Search Counts',
            'singular_name' => 'Search Count',
        ),
        'public'       => false,
        'hierarchical' => false,
        'show_ui'      => false,
        // Logs are private posts; the default counter only counts published ones.
        'update_count_callback' => '_update_generic_term_count',
    ));
}
add_action('init', 'snn_register_search_logs_taxonomies');

/** How often a word was searched: its own number. Older words only have the number of their entries. */
function snn_search_count($term) {
    return max((int) get_term_meta($term->term_id, 'searches', true), (int) $term->count);
}

function snn_log_search_query($query) {
    $query = trim(sanitize_text_field((string) $query));
    if ('' === $query || get_option('snn_search_logging_enabled') !== '1') {
        return;
    }
    $query = mb_substr($query, 0, 190);
    $term  = get_term_by('name', $query, 'snn_search_count');
    if (!$term) {
        $new  = wp_insert_term(wp_slash($query), 'snn_search_count');
        $term = is_wp_error($new) ? null : get_term($new['term_id'], 'snn_search_count');
    }
    if ($term) {
        update_term_meta($term->term_id, 'searches', snn_search_count($term) + 1);
    }
    $post_id = wp_insert_post(array('post_type' => 'snn_search_logs', 'post_status' => 'private', 'post_title' => wp_slash($query)));
    if ($post_id && $term) {
        wp_set_object_terms($post_id, (int) $term->term_id, 'snn_search_count');
    }
    snn_trim_search_logs();
}

/** Keeps the newest entries up to the limit, and at most 1,000 different words (the rarest and oldest go). */
function snn_trim_search_logs() {
    $limit = max(1, (int) get_option('snn_search_log_size_limit', 100));
    foreach (get_posts(array('post_type' => 'snn_search_logs', 'post_status' => 'any', 'posts_per_page' => 200, 'offset' => $limit, 'orderby' => 'ID', 'order' => 'DESC', 'fields' => 'ids')) as $id) {
        wp_delete_post($id, true);
    }
    if ((int) wp_count_terms(array('taxonomy' => 'snn_search_count', 'hide_empty' => false)) > 1000) {
        $words = get_terms(array('taxonomy' => 'snn_search_count', 'hide_empty' => false, 'orderby' => 'term_id', 'order' => 'ASC'));
        usort($words, fn($a, $b) => snn_search_count($a) <=> snn_search_count($b)); // stable: the oldest first
        foreach (array_slice($words, 0, count($words) - 1000) as $word) {
            wp_delete_term($word->term_id, 'snn_search_count');
        }
    }
}

// The first page of a search by a visitor. Page 2 and the feed of the same search are not a new search.
add_action('pre_get_posts', function ($query) {
    if ($query->is_main_query() && $query->is_search() && !is_admin() && !$query->is_paged() && !$query->is_feed()) {
        snn_log_search_query($query->get('s'));
    }
});

/** The 100 words searched most. */
function snn_top_searches() {
    $terms = get_terms(array('taxonomy' => 'snn_search_count', 'hide_empty' => false));
    $terms = is_wp_error($terms) ? array() : $terms;
    usort($terms, fn($a, $b) => snn_search_count($b) <=> snn_search_count($a));
    return array_slice($terms, 0, 100);
}

// Render Search Logs admin page
function snn_render_search_logs_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    if ('POST' === ($_SERVER['REQUEST_METHOD'] ?? '')) {
        check_admin_referer('snn_search_logs');
    }
    // Process form submissions
    if (isset($_POST['snn_search_logging_submit'])) {
        // Update "Enable Search Logging" setting
        $enabled = isset($_POST['snn_search_logging_enabled']) ? '1' : '0';
        update_option('snn_search_logging_enabled', $enabled);

        // Update maximum log size limit
        if (isset($_POST['snn_search_log_size_limit'])) {
            update_option('snn_search_log_size_limit', max(1, intval($_POST['snn_search_log_size_limit'])));
            snn_trim_search_logs();
        }
    }

    // IP addresses and browsers that older versions stored
    $private = get_terms(array('taxonomy' => array('snn_ip_address', 'snn_user_agent'), 'hide_empty' => false));
    $private = is_wp_error($private) ? array() : $private;
    if (isset($_POST['snn_clean_search_logs'])) {
        foreach ($private as $term) {
            wp_delete_term($term->term_id, $term->taxonomy);
        }
        $private = array();
        echo '<div class="updated"><p>' . esc_html__('The stored IP addresses and browsers have been removed.', 'snn') . '</p></div>';
    }

    // Process "Clear All Logs" button
    if (isset($_POST['snn_clear_search_logs'])) {
        // Delete all snn_search_logs posts
        $logs_to_delete = get_posts(array(
            'post_type'      => 'snn_search_logs',
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ));
        if (!empty($logs_to_delete)) {
            foreach ($logs_to_delete as $log_id) {
                wp_delete_post($log_id, true);
            }
        }
    echo '<div class="updated"><p>' . __('All search logs have been cleared.', 'snn') . '</p></div>';
    }

    // Process "Clear Top 100 Searches" button
    if (isset($_POST['snn_clear_top_searches'])) {
        $terms = snn_top_searches();
        if (!is_wp_error($terms) && !empty($terms)) {
            foreach ($terms as $term) {
                wp_delete_term($term->term_id, 'snn_search_count');
            }
            echo '<div class="updated"><p>' . __('Top 100 searches have been cleared.', 'snn') . '</p></div>';
        } else {
            echo '<div class="notice notice-info"><p>' . __('No top searches found to clear.', 'snn') . '</p></div>';
        }
    }

    $logging_enabled = get_option('snn_search_logging_enabled') === '1';
    $log_size_limit  = get_option('snn_search_log_size_limit', 100);
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(__('Search Logs', 'snn')); ?></h1>
        <?php if ($private) : ?>
            <form method="post" class="notice notice-warning"><p>
                <?php wp_nonce_field('snn_search_logs'); ?>
                <?php esc_html_e('Older entries still hold IP addresses and browsers. New entries never do.', 'snn'); ?>
                <button class="button" name="snn_clean_search_logs" value="1"><?php esc_html_e('Remove them', 'snn'); ?></button>
            </p></form>
        <?php endif; ?>

        <form method="post" action="">
            <?php wp_nonce_field('snn_search_logs'); ?>
            <label>
                <input type="checkbox" name="snn_search_logging_enabled" 
                       <?php checked($logging_enabled); ?> >
                <?php echo esc_html(__('Enable Search Logging', 'snn')); ?>
            </label>
            <br><br>

            <label>
                <?php echo esc_html(__('Maximum number of logs to keep:', 'snn')); ?>
                <input type="number" name="snn_search_log_size_limit" 
                       value="<?php echo esc_attr($log_size_limit); ?>" 
                       min="1" style="width: 100px;">
            </label>
            <br><br>

            <?php submit_button(__('Save Changes', 'snn'), 'primary', 'snn_search_logging_submit', false); ?>
        </form>

        <?php if ($logging_enabled): ?>
            <form method="post" action="" style="display:inline-block; margin-right:10px;">
                <?php wp_nonce_field('snn_search_logs'); ?>
                <?php submit_button(__('Clear All Logs', 'snn'), 'delete', 'snn_clear_search_logs'); ?>
            </form>
            <form method="post" action="" style="display:inline-block;">
                <?php wp_nonce_field('snn_search_logs'); ?>
                <?php submit_button(__('Clear Top 100 Searches', 'snn'), 'delete', 'snn_clear_top_searches'); ?>
            </form>

            <div style="display: flex; gap: 20px; margin-top:20px;">
                <!-- Search Logs Table -->
                <div style="flex: 1;">
                    <h2><?php echo esc_html(__('Recent Search Logs', 'snn')); ?></h2>
                    <?php
                    $paged = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
                    $logs_per_page = 100;

                    $args = array(
                        'post_type'      => 'snn_search_logs',
                        'post_status'    => 'any',
                        'posts_per_page' => $logs_per_page,
                        'paged'          => $paged,
                        'orderby'        => 'date',
                        'order'          => 'DESC',
                    );
                    $logs_query = new WP_Query($args);
                    $logs = $logs_query->posts;
                    ?>

                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php echo esc_html(__('Search Query', 'snn')); ?></th>
                                <th><?php echo esc_html(__('Date', 'snn')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            if ($logs) {
                                foreach ($logs as $log) {
                                    ?>
                                    <tr>
                                        <td><?php echo esc_html($log->post_title); ?></td>
                                        <td><?php echo esc_html(get_the_date('', $log->ID)); ?></td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                ?>
                                <tr>
                                    <td colspan="2"><?php echo esc_html(__('No logs found.', 'snn')); ?></td>
                                </tr>
                                <?php
                            }
                            ?>
                        </tbody>
                    </table>

                    <?php
                    // Pagination
                    $total_pages = $logs_query->max_num_pages;

                    if ($total_pages > 1) {
                        echo '<div class="tablenav bottom">';
                        echo paginate_links(array(
                            'base'    => add_query_arg('paged', '%#%'),
                            'format'  => '',
                            'current' => $paged,
                            'total'   => $total_pages,
                        ));
                        echo '</div>';
                    }

                    wp_reset_postdata();
                    ?>
                </div>

                <!-- Top 100 Searches Table -->
                <div style="flex: 1;">
                    <h2><?php echo esc_html(__('Top 100 Searches', 'snn')); ?></h2>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php echo esc_html(__('Search Query', 'snn')); ?></th>
                                <th><?php echo esc_html(__('Count', 'snn')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $terms = snn_top_searches();

                            if ($terms && !is_wp_error($terms)) {
                                foreach ($terms as $term) {
                                    ?>
                                    <tr>
                                        <td><?php echo esc_html($term->name); ?></td>
                                        <td><?php echo esc_html(snn_search_count($term)); ?></td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                ?>
                                <tr>
                                    <td colspan="2"><?php echo esc_html(__('No searches found.', 'snn')); ?></td>
                                </tr>
                                <?php
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
}
?>

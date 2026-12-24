<?php
/**
 * REST addresses that visitors cannot read, and "Hide user names from visitors". The switches are on SNN Settings →
 * Security Settings (security-page.php). Logged-in people keep their access.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Blocked addresses, checked where WordPress answers them and with its own rule (the whole address, capitals do not matter,
 * no slash at the end). Requests from inside count too, such as the author in posts?_embed.
 */
add_filter('rest_pre_dispatch', function($result, $server, $request) {
    if (null !== $result || is_user_logged_in()) {
        return $result;
    }
    $options = (array) get_option('snn_security_options', []);
    $routes  = array_filter((array) ($options['disabled_rest_endpoints'] ?? []), 'is_string');
    if (!empty($options['hide_user_names'])) {
        $routes[] = '/wp/v2/users(/.*)?';
    }
    $path = '/' . trim($request->get_route(), '/');
    foreach ($routes as $route) {
        if (0 === strcasecmp($path, $route) || @preg_match('@^' . $route . '$@i', $path)) {
            return new WP_Error('rest_forbidden_endpoint', __('This endpoint is not available for non-logged-in users.', 'snn'), ['status' => 401]);
        }
    }
    return $result;
}, 5, 3);

/* "Hide user names from visitors": the other ways to a user name */
function snn_hide_user_names() {
    return !is_user_logged_in() && !empty(((array) get_option('snn_security_options', []))['hide_user_names']);
}
add_filter('oembed_response_data', function($data) {
    if (snn_hide_user_names()) {
        unset($data['author_name'], $data['author_url']);
    }
    return $data;
}, 20);
// ?author=1 forwards to /author/<user name>/: answer with "not found" before WordPress does.
add_action('template_redirect', function() {
    if (isset($_GET['author']) && snn_hide_user_names()) {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
        remove_action('template_redirect', 'redirect_canonical');
    }
}, 1);
add_filter('the_author', fn($name) => is_feed() && snn_hide_user_names() ? get_bloginfo('name') : $name);
add_filter('wp_sitemaps_add_provider', fn($provider, $name) => 'users' === $name && !empty(((array) get_option('snn_security_options', []))['hide_user_names']) ? false : $provider, 10, 2);

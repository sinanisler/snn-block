<?php
if (!defined('ABSPATH')) {
    exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// LOGIN URL SECURITY
// Hides /wp-login.php behind a custom slug. Blocks direct access to wp-login.php
// and serves the login form at the custom slug instead.
//
// EMERGENCY RECOVERY: If you get locked out, add this line to wp-config.php:
//   define('SNN_DISABLE_CUSTOM_LOGIN', true);
// This bypasses the feature entirely and restores normal wp-login.php access.
// ─────────────────────────────────────────────────────────────────────────────

if (defined('SNN_DISABLE_CUSTOM_LOGIN') && SNN_DISABLE_CUSTOM_LOGIN) {
    return;
}

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

function snn_custom_login_is_enabled() {
    $options = get_option('snn_security_options', array());
    return !empty($options['enable_custom_login_url']);
}

function snn_custom_login_get_slug() {
    $options = get_option('snn_security_options', array());
    $slug    = isset($options['custom_login_slug']) ? $options['custom_login_slug'] : 'snn';
    $slug    = strtolower(preg_replace('/[^a-z0-9\-]/', '', $slug));
    return !empty($slug) ? $slug : 'snn';
}

function snn_custom_login_url($scheme = null) {
    return trailingslashit(home_url('/' . snn_custom_login_get_slug(), $scheme));
}

/** Why this address cannot be the login, or ''. */
function snn_custom_login_problem($slug) {
    $taken = array('wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login', 'admin', 'login', 'dashboard', 'feed', 'rss', 'page', 'comments', 'search', 'author', 'category', 'tag', 'embed', 'sitemap', 'favicon', 'robots');
    if ('' === $slug) {
        return __('Enter an address for the login.', 'snn');
    }
    if (in_array($slug, array('admin', 'login', 'dashboard'), true)) {
        return __('WordPress sends visitors from this address to the login, so it hides nothing. Choose another one.', 'snn');
    }
    $objects = array_merge(get_post_types(array(), 'objects'), get_taxonomies(array(), 'objects'));
    foreach ($objects as $object) {
        if (!empty($object->rewrite['slug'])) {
            $taken[] = strtok(trim($object->rewrite['slug'], '/'), '/');
        }
    }
    if (preg_match('/^[a-z]{2}(-[a-z]{2})?$/', $slug)) {
        return __('This could be the address of a language. Choose a longer one.', 'snn');
    }
    if (in_array($slug, $taken, true) || get_posts(array('name' => $slug, 'post_type' => array_values(get_post_types(array('public' => true))), 'post_status' => array('publish', 'private', 'draft', 'future', 'pending'), 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true))) {
        /* translators: %s: an address */
        return sprintf(__('/%s/ is already used on this website. The login address was not changed.', 'snn'), $slug);
    }
    return '';
}

// A page made later cannot take the address of the login.
foreach (array('wp_unique_post_slug_is_bad_hierarchical_slug', 'wp_unique_post_slug_is_bad_flat_slug') as $snn_filter) {
    add_filter($snn_filter, function ($bad, $slug) {
        return $bad || (snn_custom_login_is_enabled() && $slug === snn_custom_login_get_slug());
    }, 10, 2);
}
unset($snn_filter);

// ─────────────────────────────────────────────────────────────────────────────
// 1. BLOCK direct /wp-login.php access
//    The init hook fires during wp-login.php execution (it boots via wp-load.php
//    which triggers the full WordPress init sequence including this hook).
//    We redirect before wp-login.php outputs anything.
// ─────────────────────────────────────────────────────────────────────────────

add_action('init', 'snn_block_direct_wplogin', 1);

function snn_block_direct_wplogin() {
    if (!snn_custom_login_is_enabled()) {
        return;
    }

    // Never block AJAX, Cron, or WP-CLI contexts
    if (
        (defined('DOING_AJAX') && DOING_AJAX) ||
        (defined('DOING_CRON') && DOING_CRON) ||
        (defined('WP_CLI')    && WP_CLI)
    ) {
        return;
    }

    // Block unauthenticated /wp-admin access BEFORE auth_redirect() runs.
    // auth_redirect() calls wp_login_url() which would expose the secret slug
    // in the browser address bar. Redirect to homepage silently instead.
    // admin-post.php takes forms of visitors (admin_post_nopriv_*): it shows no login.
    if (is_admin() && !is_user_logged_in() && 'admin-post.php' !== ($GLOBALS['pagenow'] ?? '')) {
        wp_safe_redirect(home_url('/'));
        exit;
    }

    global $pagenow;
    if ('wp-login.php' !== $pagenow) {
        return;
    }

    // Redirect silently to homepage — no hint a login page exists
    wp_safe_redirect(home_url('/'));
    exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. SERVE the login form at the custom slug
//    template_redirect fires during normal WordPress routing before any template
//    is rendered, giving us a clean interception point for the custom slug URL.
// ─────────────────────────────────────────────────────────────────────────────

add_action('template_redirect', 'snn_serve_custom_login_slug', 1);

// WordPress sends /login to the login page, which would give the hidden address away.
add_action('template_redirect', function () {
    if (snn_custom_login_is_enabled()) {
        remove_action('template_redirect', 'wp_redirect_admin_locations', 1000);
    }
}, 0);

function snn_serve_custom_login_slug() {
    if (!snn_custom_login_is_enabled()) {
        return;
    }

    $slug         = snn_custom_login_get_slug();
    $request_uri  = isset($_SERVER['REQUEST_URI']) ? rawurldecode($_SERVER['REQUEST_URI']) : '';
    $request_path = untrailingslashit(parse_url($request_uri, PHP_URL_PATH) ?: '/');
    $parsed_home  = wp_parse_url(home_url());
    $home_path    = isset($parsed_home['path']) ? untrailingslashit($parsed_home['path']) : '';

    $is_custom_login = false;

    if (get_option('permalink_structure')) {
        // Pretty permalinks: compare by path
        $custom_path = untrailingslashit($home_path . '/' . $slug);
        if ($request_path === $custom_path) {
            $is_custom_login = true;
        }
    } else {
        // Plain permalinks: detect as a query variable (?my-slug with empty value)
        if (isset($_GET[$slug]) && '' === $_GET[$slug]) {
            $is_custom_login = true;
        }
    }

    if (!$is_custom_login) {
        return;
    }

    // No page has this address, so WordPress had already answered "not found".
    status_header(200);

    // Crucial: prevent browsers/proxies from caching the login page
    nocache_headers();

    // Set SCRIPT_NAME so wp-login.php generates correct form action URLs
    $_SERVER['SCRIPT_NAME'] = '/' . $slug;

    // PHP 8.x raises E_WARNING for undefined variables that wp-login.php
    // intentionally leaves unset in certain code paths (e.g. $user_login,
    // $error on first page load). Suppress only those specific warnings so
    // they don't leak into the login page HTML.
    set_error_handler( function ( $errno, $errstr, $errfile ) {
        if ( $errno === E_WARNING
            && basename( $errfile ) === 'wp-login.php'
            && strpos( $errstr, 'Undefined variable' ) !== false
        ) {
            return true; // silently swallow this warning
        }
        return false; // everything else: let the default handler run
    } );
    // Restore the previous handler on shutdown (wp-login.php exits, so a
    // normal restore_error_handler() call after require is never reached).
    register_shutdown_function( 'restore_error_handler' );

    // Load WordPress's actual login page — all actions (login, logout,
    // lostpassword, rp, resetpass, register, postpass) work automatically
    require_once ABSPATH . 'wp-login.php';
    exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. URL FILTERS
//    Rewrite every wp-login.php URL WordPress generates to the custom slug.
//    Covers: site_url(), login_url(), logout_url(), lostpassword_url(),
//    register_url(), and any wp_redirect() calls.
// ─────────────────────────────────────────────────────────────────────────────

function snn_rewrite_login_url($url, $scheme = null) {
    if (strpos($url, 'wp-login.php') === false) {
        return $url;
    }
    $parts      = explode('?', $url, 2);
    $query_args = array();
    if (!empty($parts[1])) {
        parse_str($parts[1], $query_args);
    }
    $base = snn_custom_login_url($scheme);
    return !empty($query_args)
        ? add_query_arg($query_args, untrailingslashit($base))
        : $base;
}

add_filter('site_url', function ($url, $path, $scheme, $blog_id) {
    return snn_custom_login_is_enabled() ? snn_rewrite_login_url($url, $scheme) : $url;
}, 10, 4);

add_filter('network_site_url', function ($url, $path, $scheme) {
    return snn_custom_login_is_enabled() ? snn_rewrite_login_url($url, $scheme) : $url;
}, 10, 3);

add_filter('login_url', function ($url, $redirect, $force_reauth) {
    if (!snn_custom_login_is_enabled()) return $url;
    $new = snn_custom_login_url();
    if ($redirect)     $new = add_query_arg('redirect_to', urlencode($redirect), $new);
    if ($force_reauth) $new = add_query_arg('reauth', '1', $new);
    return $new;
}, 10, 3);

add_filter('logout_url', function ($url, $redirect) {
    return snn_custom_login_is_enabled() ? snn_rewrite_login_url($url) : $url;
}, 10, 2);

add_filter('lostpassword_url', function ($url, $redirect) {
    return snn_custom_login_is_enabled() ? snn_rewrite_login_url($url) : $url;
}, 10, 2);

add_filter('register_url', function ($url) {
    return snn_custom_login_is_enabled() ? snn_rewrite_login_url($url) : $url;
}, 10, 1);

// Catch any remaining wp-login.php redirects (e.g. ?checkemail=confirm after lost password)
add_filter('wp_redirect', function ($location, $status) {
    if (!snn_custom_login_is_enabled()) return $location;

    if (strpos($location, 'wp-login.php') !== false) {
        return snn_rewrite_login_url($location);
    }

    return $location;
}, 10, 2);

// ─────────────────────────────────────────────────────────────────────────────
// 4. FIX PASSWORD RESET EMAIL LINKS
//    WordPress generates the reset link using site_url('wp-login.php?...')
//    inside retrieve_password(). The site_url filter above handles most cases,
//    but we also filter the message body directly as a safety net.
// ─────────────────────────────────────────────────────────────────────────────

add_filter('retrieve_password_message', function ($message, $key, $user_login, $user_data) {
    if (!snn_custom_login_is_enabled()) return $message;

    $reset_url = add_query_arg(
        array('action' => 'rp', 'key' => $key, 'login' => rawurlencode($user_login)),
        snn_custom_login_url()
    );

    // Replace any remaining wp-login.php reset URL in the email body
    $message = preg_replace(
        '#https?://[^\s]+/wp-login\.php\?[^\s\r\n]+#',
        $reset_url,
        $message
    );

    return $message;
}, 10, 4);

// ─────────────────────────────────────────────────────────────────────────────
// 5. SETTINGS FIELD
//    Registered via admin_init — adds the checkbox + slug input to the
//    Security Settings admin page.
// ─────────────────────────────────────────────────────────────────────────────

add_action('admin_init', function () {
    add_settings_field(
        'custom_login_url',
        __('Hidden login address', 'snn'),
        'snn_custom_login_url_field_cb',
        'snn-security',
        'snn_security_login_section'
    );
});

function snn_custom_login_url_field_cb() {
    $options  = get_option('snn_security_options', array());
    $enabled  = !empty($options['enable_custom_login_url']);
    $slug     = isset($options['custom_login_slug']) ? $options['custom_login_slug'] : 'snn';
    $slug     = strtolower(preg_replace('/[^a-z0-9\-]/', '', $slug));
    if (empty($slug)) $slug = 'snn';

    $home_url = untrailingslashit(home_url());
    ?>
    <input type="checkbox"
           id="snn_enable_custom_login_url"
           name="snn_security_options[enable_custom_login_url]"
           value="1"
           <?php checked($enabled); ?>>
    <label for="snn_enable_custom_login_url"><?php esc_html_e('Move the login to an address of your own. /wp-login.php and /wp-admin then lead visitors to the home page.', 'snn'); ?></label>

    <div id="snn_custom_login_slug_wrap" style="padding-left: 40px; margin-top: 8px;">
        <label>
            <strong><?php esc_html_e('Login Slug:', 'snn'); ?></strong><br>
            <div style="display: flex; align-items: center; margin-top: 4px;">
                <span style="font-size: 13px; color: #555; background: #f0f0f1; padding: 0 8px; border: 1px solid #8c8f94; border-right: none; line-height: 30px; border-radius: 3px 0 0 3px; white-space: nowrap;"><?php echo esc_html($home_url); ?>/</span>
                <input type="text"
                       id="snn_custom_login_slug"
                       name="snn_security_options[custom_login_slug]"
                       value="<?php echo esc_attr($slug); ?>"
                       style="width: 140px !important; margin: 0 !important; border-radius: 0 3px 3px 0 !important;"
                       placeholder="snn"
                       autocomplete="off"
                       spellcheck="false">
            </div>
        </label>
        <p style="color: #666; margin-top: 6px;"><?php esc_html_e('Allowed: lowercase letters (a-z), numbers (0-9), dashes (-). No spaces or special characters. Default: snn', 'snn'); ?></p>

        <?php if ($enabled) : ?>
        <div style="margin-top: 10px; padding: 10px 14px; background: #fff8e1; border-left: 4px solid #ffc107; border-radius: 2px;">
            <strong><?php esc_html_e('Your current login URL:', 'snn'); ?></strong>
            <a href="<?php echo esc_url($home_url . '/' . $slug); ?>" target="_blank" rel="noopener"><?php echo esc_html($home_url . '/' . $slug); ?></a>
            <br><br>
            <strong><?php esc_html_e('Emergency recovery:', 'snn'); ?></strong>
            <?php esc_html_e('If you get locked out, add this line to your wp-config.php to restore normal login access:', 'snn'); ?>
            <br>
            <code style="background: #f5f5f5; padding: 3px 8px; display: inline-block; margin-top: 6px; user-select: all; font-size: 12px;">define('SNN_DISABLE_CUSTOM_LOGIN', true);</code>
        </div>
        <?php endif; ?>
    </div>

    <script>
    (function () {
        var cb    = document.getElementById('snn_enable_custom_login_url');
        var wrap  = document.getElementById('snn_custom_login_slug_wrap');
        var input = document.getElementById('snn_custom_login_slug');

        function toggle() {
            if (wrap) wrap.style.display = cb.checked ? 'block' : 'none';
        }
        toggle();
        if (cb) cb.addEventListener('change', toggle);

        // Strip invalid characters in real-time
        if (input) {
            input.addEventListener('input', function () {
                this.value = this.value.toLowerCase().replace(/[^a-z0-9\-]/g, '');
            });
        }

        // Prevent saving an empty slug — fall back to 'snn'
        var form = cb ? cb.closest('form') : null;
        if (form) {
            form.addEventListener('submit', function () {
                if (cb.checked && input && input.value.trim() === '') {
                    input.value = 'snn';
                }
            });
        }
    })();
    </script>
    <?php
}

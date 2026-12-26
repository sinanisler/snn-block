<?php
/**
 * The start page of SNN Settings: groups, search, the state of each page; export and import of all settings.
 * Screen: start.js. Route: snn/v1/settings-transfer. docs/settings.md
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Settings_Start {

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 5 );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/settings-transfer', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => fn() => current_user_can( 'manage_options' ) ) );
		} );
	}

	public static function assets() {
		if ( 'snn-settings' !== ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$url = SNN_URL . 'includes/features/';
		wp_enqueue_style( 'snn-start-shared', $url . 'seo/assets/admin.css', array(), (string) filemtime( SNN_PATH . 'includes/features/seo/assets/admin.css' ) );
		wp_enqueue_style( 'snn-start', $url . 'settings/start.css', array( 'snn-start-shared' ), (string) filemtime( __DIR__ . '/start.css' ) );
		wp_enqueue_script( 'snn-start', $url . 'settings/start.js', array( 'wp-i18n', 'wp-api-fetch' ), (string) filemtime( __DIR__ . '/start.js' ), true );
		wp_set_script_translations( 'snn-start', 'snn', SNN_PATH . 'languages' );
		wp_add_inline_script( 'snn-start', 'window.snnStart = ' . wp_json_encode( array( 'areas' => (object) self::areas(), 'name' => sanitize_title( get_bloginfo( 'name' ) ) ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/** What can be exported: name of the area => label. */
	private static function areas() {
		$out = array();
		foreach ( SNN_Settings::all() as $id => $a ) {
			if ( current_user_can( $a['cap'] ) && ( $a['history'] || 'content' === $id ) ) {
				$out[ $id ] = $a['label'];
			}
		}
		return $out;
	}

	/* ---------- the page ---------- */

	private static function groups() {
		return array(
			__( 'Look and editing', 'snn' )     => array( 'snn-setup', 'snn-admin-design', 'snn-other-settings', 'snn-block-editor-settings', 'snn-interactions', 'snn-accessibility-settings', 'snn-media-settings' ),
			__( 'Content and search', 'snn' )   => array( 'snn-custom-post-types', 'snn-custom-fields', 'snn-translation', 'snn-seo-settings', 'snn-301-redirects', 'snn-search-logs' ),
			__( 'Security and privacy', 'snn' ) => array( 'snn-security', 'snn-role-management', 'snn-cookie-settings', 'snn-activity-log' ),
			__( 'Mail and services', 'snn' )    => array( 'snn-smtp-settings', 'snn-mail-logs', 'snn-integrations' ),
			__( 'AI and code', 'snn' )          => array( 'snn-ai-settings', 'snn-ai-agent-settings', 'snn-mcp-settings', 'snn-custom-codes-snippets' ),
		);
	}

	/** One line on how a page is set, or ''. array( text, good, bad or '' ). */
	private static function state( $page ) {
		$on   = fn( $yes ) => $yes ? array( __( 'On', 'snn' ), 'good' ) : array( __( 'Off', 'snn' ), '' );
		$area = function ( $id ) {
			return SNN_Settings::get( $id ) ? SNN_Settings::load( $id ) : array();
		};
		switch ( $page ) {
			case 'snn-security':
				$n = count( array_filter( SNN_Security_Page::checks(), fn( $c ) => 'bad' === $c[0] ) );
				return $n ? array( sprintf( /* translators: %d: number */ _n( '%d thing is open', '%d things are open', $n, 'snn' ), $n ), 'bad' ) : array( __( 'Nothing important is open', 'snn' ), 'good' );
			case 'snn-301-redirects':
				$n = count( SNN_Redirects::all() );
				return array( sprintf( /* translators: %d: number */ _n( '%d redirect', '%d redirects', $n, 'snn' ), $n ), '' );
			case 'snn-custom-post-types':
				$n = count( SNN_Content_Model::types() );
				return array( sprintf( /* translators: %d: number */ _n( '%d own post type', '%d own post types', $n, 'snn' ), $n ), '' );
			case 'snn-custom-fields':
				$n = count( SNN_Fields::groups() );
				return array( sprintf( /* translators: %d: number */ _n( '%d field group', '%d field groups', $n, 'snn' ), $n ), '' );
			case 'snn-custom-codes-snippets':
				$s = $area( 'snippets' );
				$n = count( array_filter( $s['snippets'], fn( $r ) => $r['on'] ) );
				return $s['on'] ? array( sprintf( /* translators: %d: number */ _n( '%d snippet runs', '%d snippets run', $n, 'snn' ), $n ), $n ? 'good' : '' ) : $on( false );
			case 'snn-role-management':
				$n = count( wp_roles()->roles );
				return array( sprintf( /* translators: %d: number */ _n( '%d role', '%d roles', $n, 'snn' ), $n ), '' );
			case 'snn-translation':
				$n = count( SNN_TR_Languages::targets() );
				return $n ? array( sprintf( /* translators: %d: number */ _n( '%d more language', '%d more languages', $n, 'snn' ), $n ), 'good' ) : $on( false );
			case 'snn-seo-settings':
				return $on( $area( 'seo' )['enabled'] ?? false );
			case 'snn-cookie-settings':
				return $on( $area( 'cookies' )['on'] ?? false );
			case 'snn-smtp-settings':
				return $on( $area( 'mail' )['enabled'] ?? false );
			case 'snn-mail-logs':
				return $on( $area( 'mail' )['log'] ?? false );
			case 'snn-activity-log':
				return $on( $area( 'activity-logs' )['on'] ?? false );
			case 'snn-search-logs':
				return $on( $area( 'search-logs' )['on'] ?? false );
			case 'snn-ai-settings':
				return $on( $area( 'ai' )['enabled'] ?? false );
			case 'snn-ai-agent-settings':
				return $on( $area( 'ai-agent' )['enabled'] ?? false );
			case 'snn-mcp-settings':
				return $on( snn_mcp_is_enabled() );
			case 'snn-accessibility-settings':
				return $on( $area( 'accessibility' )['enqueue_accessibility'] ?? false );
			case 'snn-integrations':
				$n = count( array_filter( call_user_func( SNN_Settings::get( 'integrations' )['keys'] ) ) );
				return array( sprintf( /* translators: %d: number */ _n( '%d key saved', '%d keys saved', $n, 'snn' ), $n ), '' );
		}
		return array( '', '' );
	}

	/** What people look for on a page: found by the search and shown under its name. The texts are the ones of the pages. */
	private static function finds( $page ) {
		$all = array(
			'snn-setup'                 => array( __( 'Onboarding', 'snn' ), __( 'Design presets', 'snn' ), __( 'Color palette', 'snn' ), __( 'Fonts', 'snn' ), __( 'Patterns', 'snn' ), __( 'Start over', 'snn' ) ),
			'snn-admin-design'          => array( __( 'Logo', 'snn' ), __( 'Menu', 'snn' ), __( 'Top bar', 'snn' ), __( 'Login page', 'snn' ), __( 'Dashboard', 'snn' ), __( 'Footer', 'snn' ), 'White Label' ),
			'snn-other-settings'        => array( __( 'Comments', 'snn' ), __( 'Versions', 'snn' ), __( 'Prepare changes in a copy', 'snn' ), __( 'No product reviews either', 'snn' ), __( 'Show pictures in the lists', 'snn' ) ),
			'snn-block-editor-settings' => array( __( 'Disable Core Blocks', 'snn' ), __( 'Disable Fullscreen Mode', 'snn' ), __( 'Disable Welcome Guide Popup', 'snn' ), __( 'Enable Top Toolbar', 'snn' ) ),
			'snn-interactions'          => array( 'GSAP', 'Lenis', __( 'Enable Page Transitions', 'snn' ), __( 'Enable Lenis Smooth Scroll', 'snn' ) ),
			'snn-accessibility-settings' => array( __( 'Enable Accessibility Widget', 'snn' ) ),
			'snn-media-settings'        => array( 'SVG', 'JSON', 'Lottie', __( 'Extra Upload Formats', 'snn' ), __( 'Enable Media Categories', 'snn' ), __( 'Force Optimized Uploads', 'snn' ) ),
			'snn-custom-post-types'     => array( __( 'Taxonomies', 'snn' ), __( 'Rewrite Slug', 'snn' ), 'CPT' ),
			'snn-custom-fields'         => array( __( 'Field Groups', 'snn' ), __( 'Fields', 'snn' ), 'ACF', __( 'Options pages', 'snn' ) ),
			'snn-translation'           => array( __( 'Languages', 'snn' ), __( 'Language switcher', 'snn' ), __( 'Review', 'snn' ) ),
			'snn-seo-settings'          => array( __( 'Titles and descriptions', 'snn' ), 'Sitemap', 'robots.txt', 'llms.txt', 'Google Search Console', 'Bing', 'Schema', __( 'Breadcrumbs', 'snn' ) ),
			'snn-301-redirects'         => array( '301', '302', '410', '404', __( 'Not found', 'snn' ) ),
			'snn-search-logs'           => array( __( 'What visitors search for', 'snn' ) ),
			'snn-security'              => array( __( 'Limit wrong passwords', 'snn' ), __( 'Hidden login address', 'snn' ), 'Turnstile', 'Captcha', __( 'Hide user names', 'snn' ), __( 'Close XML-RPC', 'snn' ), 'REST API', __( 'Send security headers', 'snn' ), __( 'Block file editing in the admin area', 'snn' ), 'Gravatar', 'Emoji', 'RSS', __( 'Redirect after login', 'snn' ) ),
			'snn-role-management'       => array( __( 'Roles', 'snn' ), __( 'Capabilities', 'snn' ) ),
			'snn-cookie-settings'       => array( __( 'Cookie banner', 'snn' ), 'Google Consent Mode', 'YouTube', 'Analytics', 'GDPR', 'DSGVO' ),
			'snn-activity-log'          => array( __( 'Who changed what', 'snn' ) ),
			'snn-smtp-settings'         => array( __( 'Sender address', 'snn' ), __( 'Mail template', 'snn' ), 'Microsoft 365', 'Gmail', 'Brevo', 'Mailgun', 'SendGrid', 'Amazon SES', 'SPF', 'DKIM', 'DMARC' ),
			'snn-mail-logs'             => array( __( 'Sent mails', 'snn' ) ),
			'snn-integrations'          => array( 'Pixabay', 'Unsplash', __( 'API key', 'snn' ) ),
			'snn-ai-settings'           => array( 'OpenRouter', __( 'API key', 'snn' ), __( 'Model', 'snn' ), 'System Prompt' ),
			'snn-ai-agent-settings'     => array( 'Chat', 'System Prompt' ),
			'snn-mcp-settings'          => array( 'Claude', 'ChatGPT', 'Token', __( 'Assistants', 'snn' ) ),
			'snn-custom-codes-snippets' => array( 'PHP', 'CSS', 'JavaScript', 'HTML', 'functions.php' ),
		);
		return $all[ $page ] ?? array();
	}

	private static function row( $page, $label, $icon ) {
		list( $text, $kind ) = self::state( $page );
		$finds               = self::finds( $page );
		printf(
			'<li data-find="%1$s"><a href="%2$s"><span class="dashicons %3$s" aria-hidden="true"></span><span class="st-n"><b>%4$s</b><em>%5$s</em><small hidden></small></span></a></li>',
			esc_attr( wp_json_encode( array_merge( array( $label ), $finds ) ) ),
			esc_url( admin_url( 'admin.php?page=' . $page ) ),
			esc_attr( $icon ),
			esc_html( $label ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped here.
			'' === $text ? '' : '<i class="' . esc_attr( $kind ) . '"></i>' . esc_html( $text )
		);
	}

	public static function page() {
		$title    = get_option( 'snn_menu_title', __( 'SNN Settings', 'snn' ) );
		$features = snn_get_features();
		$mcp      = function_exists( 'snn_mcp_is_enabled' ) ? array( 'snn-mcp-settings' => array( 'label' => 'MCP', 'dashicon' => 'dashicons-rest-api' ) ) : array();
		$shown    = array_filter( $features + $mcp, fn( $f, $slug ) => 'snn-settings' !== $slug && snn_feature_enabled( $slug ), ARRAY_FILTER_USE_BOTH );
		?>
		<div class="wrap snn-seo" id="snn-start">
			<h1><?php echo esc_html( $title ); ?></h1>
			<hr class="wp-header-end">
			<?php settings_errors(); ?>
			<div class="st-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" id="st-q" placeholder="<?php esc_attr_e( 'Search settings, for example Turnstile or sitemap', 'snn' ); ?>" aria-label="<?php esc_attr_e( 'Search settings', 'snn' ); ?>" autocomplete="off"></div>
			<p id="st-none" role="status" hidden></p>
			<?php
			$left = $shown;
			foreach ( self::groups() + array( __( 'More', 'snn' ) => null ) as $name => $pages ) {
				$rows = null === $pages ? $left : array_intersect_key( array_replace( array_fill_keys( $pages, null ), array_intersect_key( $shown, array_flip( $pages ) ) ), $shown );
				if ( ! $rows ) {
					continue;
				}
				$left = array_diff_key( $left, $rows );
				echo '<section class="st-group"><h2>' . esc_html( $name ) . '</h2><ul>';
				foreach ( $rows as $slug => $f ) {
					self::row( $slug, $f['label'], $f['dashicon'] );
				}
				echo '</ul></section>';
			}
			?>
			<section class="snn-seo-card" id="st-move">
				<h2><?php esc_html_e( 'Export and import', 'snn' ); ?></h2>
				<p><?php esc_html_e( 'All settings as one file, as a copy or for another website. Keys, passwords, logs and the permissions of assistants are never in it. Colours and fonts have their own export in Global styles.', 'snn' ); ?></p>
				<p class="st-buttons"><button type="button" class="button" id="st-export"><?php esc_html_e( 'Export…', 'snn' ); ?></button> <label class="button" for="st-file"><?php esc_html_e( 'Import…', 'snn' ); ?></label><input type="file" id="st-file" accept=".json,application/json" class="screen-reader-text"></p>
				<div id="st-panel" aria-live="polite"></div>
			</section>
			<details class="snn-seo-card" id="st-features">
				<summary><b><?php esc_html_e( 'Features', 'snn' ); ?></b> <span class="snn-seo-soft"><?php
					$off = count( array_intersect( snn_get_disabled_features(), array_keys( $features ) ) );
					/* translators: %d: number */
					echo esc_html( $off ? sprintf( _n( '%d is switched off', '%d are switched off', $off, 'snn' ), $off ) : __( 'All are on', 'snn' ) );
				?></span></summary>
				<form method="post" action="options.php">
					<?php settings_fields( 'snn_settings_group' ); ?>
					<p class="snn-seo-soft"><?php esc_html_e( 'A feature that is off is not loaded at all, and its page disappears. Its settings stay.', 'snn' ); ?></p>
					<p><button type="button" class="button" data-all="1"><?php esc_html_e( 'Select All', 'snn' ); ?></button> <button type="button" class="button" data-all=""><?php esc_html_e( 'Deselect All', 'snn' ); ?></button></p>
					<input type="hidden" name="snn_disabled_features[]" value="">
					<div class="st-toggles">
						<?php
						foreach ( array_diff_key( $features, array_flip( snn_get_always_on_features() ) ) as $slug => $f ) {
							$is = snn_feature_enabled( $slug );
							printf( '<label><input type="checkbox"%s><input type="hidden" name="snn_disabled_features[]" value="%s"%s> %s</label>', checked( $is, true, false ), esc_attr( $slug ), disabled( $is, true, false ), esc_html( $f['label'] ) );
						}
						?>
					</div>
					<?php submit_button( __( 'Save Changes', 'snn' ) ); ?>
				</form>
			</details>
		</div>
		<?php
	}

	/* ---------- export and import ---------- */

	public static function route( WP_REST_Request $r ) {
		$ids = array_map( 'strval', (array) $r['areas'] );
		if ( 'export' === $r['do'] ) {
			return array( 'file' => SNN_Settings::export( $ids ) );
		}
		$file = json_decode( (string) $r['file'], true );
		if ( ! is_array( $file ) || SNN_Settings::FORMAT !== ( $file['format'] ?? '' ) || ! is_array( $file['areas'] ?? null ) ) {
			return new WP_Error( 'snn_settings', __( 'This is not a settings file of SNN Settings.', 'snn' ), array( 'status' => 400 ) );
		}
		if ( 1 < (int) ( $file['version'] ?? 1 ) ) {
			return new WP_Error( 'snn_settings', __( 'This file comes from a newer version of the theme. Update the theme here first.', 'snn' ), array( 'status' => 400 ) );
		}
		$save = 'import' === $r['do'];
		$out  = array();
		// In the order of the registry: post types first, features last.
		foreach ( array_merge( array_keys( SNN_Settings::all() ), array_diff( array_keys( $file['areas'] ), array_keys( SNN_Settings::all() ) ) ) as $id ) {
			if ( ! isset( $file['areas'][ $id ] ) || ( $save && ! in_array( (string) $id, $ids, true ) ) ) {
				continue;
			}
			$plan = SNN_Settings::import( $id, $file );
			$row  = array( 'area' => $id, 'label' => SNN_Settings::get( $id )['label'] ?? $id );
			if ( ! is_wp_error( $plan ) ) {
				$row += array( 'changes' => array_map( fn( $c ) => SNN_Settings::text( $c, $id ), $plan['changes'] ), 'warnings' => $plan['warnings'] );
				$done = $save && $plan['changes'] ? SNN_Settings::store( $id, $plan['to'] ) : true;
				$save && SNN_Settings_History::has( $id ) && SNN_Settings_History::record( $id );
				$plan = is_wp_error( $done ) ? $done : $plan;
			}
			$out[] = is_wp_error( $plan ) ? array( 'error' => $plan->get_error_message() ) + $row : $row;
		}
		return array( 'site' => esc_url_raw( (string) ( $file['site'] ?? '' ) ), 'time' => sanitize_text_field( (string) ( $file['time'] ?? '' ) ), 'areas' => $out );
	}
}

SNN_Settings_Start::init();

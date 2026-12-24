<?php
/**
 * Ready services for the cookie banner: what they do, who gets the data, what is stored and for how long, and the
 * addresses that wait for a yes. Written by us from general knowledge on 24 Dec 2026 (READ), not compared one by one
 * with the providers' pages. A saved service refers to its entry and stores only what was changed, so the texts follow
 * the language of the page.
 *
 * urls: the beginning of an address is enough. fields: what the owner enters; match is a pattern for the whole value.
 * code: runs after a yes; %id% is the field. cookies: beginnings of names, to recognise them and to remove them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Cookie_Services {

	const READ = '2026-12-24';

	/** More servers of a service, each with its subdomains. Only to recognise them: what waits stands in urls. */
	const SERVERS = array(
		'google-analytics' => array( 'google-analytics.com', 'analytics.google.com' ),
		'google-ads'       => array( 'googleadservices.com', 'doubleclick.net', 'googlesyndication.com' ),
		'youtube'          => array( 'youtube.com', 'youtube-nocookie.com', 'ytimg.com', 'googlevideo.com' ),
		'vimeo'            => array( 'vimeo.com', 'vimeocdn.com' ),
		'meta-pixel'       => array( 'facebook.net' ),
		'instagram'        => array( 'instagram.com', 'cdninstagram.com' ),
		'clarity'          => array( 'clarity.ms' ),
		'hotjar'           => array( 'hotjar.com', 'hotjar.io' ),
		'linkedin'         => array( 'licdn.com', 'ads.linkedin.com' ),
		'pinterest'        => array( 'pinimg.com', 'pinterest.com' ),
		'x'                => array( 'twitter.com', 'twimg.com', 'x.com' ),
		'hubspot'          => array( 'hs-scripts.com', 'hs-analytics.net', 'hs-banner.com', 'hsforms.net', 'hsforms.com', 'hubspot.com', 'hscollectedforms.net' ),
		'calendly'         => array( 'calendly.com' ),
		'trustpilot'       => array( 'trustpilot.com' ),
		'typeform'         => array( 'typeform.com' ),
		'spotify'          => array( 'spotify.com', 'scdn.co' ),
		'soundcloud'       => array( 'soundcloud.com', 'sndcdn.com' ),
		'openstreetmap'    => array( 'openstreetmap.org' ),
		'adobe-fonts'      => array( 'typekit.net' ),
		'font-awesome'     => array( 'fontawesome.com' ),
		'tawk'             => array( 'tawk.to' ),
		'matomo'           => array( 'matomo.cloud' ),
	);

	private static $all = array();

	public static function all() {
		$locale = determine_locale();
		if ( isset( self::$all[ $locale ] ) ) {
			return self::$all[ $locale ];
		}
		$google  = array( 'provider' => 'Google Ireland Ltd., Dublin', 'country' => __( 'Ireland, USA', 'snn' ), 'policy' => 'https://policies.google.com/privacy' );
		$meta    = array( 'provider' => 'Meta Platforms Ireland Ltd., Dublin', 'country' => __( 'Ireland, USA', 'snn' ), 'policy' => 'https://www.facebook.com/privacy/policy/' );
		$ms      = array( 'provider' => 'Microsoft Ireland Operations Ltd., Dublin', 'country' => __( 'Ireland, USA', 'snn' ), 'policy' => 'https://privacy.microsoft.com/privacystatement' );
		$none    = __( 'No cookies. The IP address is sent.', 'snn' );
		$id      = fn( $label, $example, $match, $name = 'id' ) => array( 'id' => $name, 'label' => $label, 'example' => $example, 'match' => $match );
		$keeps   = fn( $time, $names ) => sprintf( /* translators: 1: time, 2: cookie names */ __( 'Up to %1$s (%2$s)', 'snn' ), $time, $names );
		$months  = fn( $n ) => sprintf( _n( '%d month', '%d months', $n, 'snn' ), $n );
		$years   = fn( $n ) => sprintf( _n( '%d year', '%d years', $n, 'snn' ), $n );
		$video   = __( 'Plays videos on this website.', 'snn' );
		$ads     = __( 'Shows whether our adverts lead to visits and orders, and shows fitting adverts on other websites.', 'snn' );
		$letters = __( 'Loads the fonts of this website from an outside server.', 'snn' );
		$list    = array(
			'google-analytics'   => $google + array(
				'name' => 'Google Analytics', 'kind' => 'statistics', 'text' => __( 'Counts visits and shows which pages are read.', 'snn' ), 'storage' => $keeps( $years( 2 ), '_ga, _ga_…' ), 'cookies' => array( '_ga', '_gid', '_gat' ),
				'urls' => array( 'https://www.googletagmanager.com/gtag/js', 'https://www.google-analytics.com/' ), 'fields' => array( $id( __( 'Measurement ID', 'snn' ), 'G-AB12CD34EF', 'G-[A-Z0-9]{4,20}' ) ),
				'code' => "<script async src=\"https://www.googletagmanager.com/gtag/js?id=%id%\"></script>\n<script>window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments);};gtag('js',new Date());gtag('config','%id%');</script>",
			),
			'google-tag-manager' => $google + array(
				'name' => 'Google Tag Manager', 'kind' => 'marketing', 'text' => __( 'Loads further services for statistics and advertising.', 'snn' ), 'storage' => __( 'No cookies of its own. The services it loads may set some.', 'snn' ),
				'urls' => array( 'https://www.googletagmanager.com/gtm.js', 'https://www.googletagmanager.com/ns.html' ), 'fields' => array( $id( __( 'Container ID', 'snn' ), 'GTM-AB12CD3', 'GTM-[A-Z0-9]{4,12}' ) ),
				'code' => "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','%id%');</script>",
			),
			'google-ads'         => $google + array(
				'name' => 'Google Ads', 'kind' => 'marketing', 'text' => $ads, 'storage' => $keeps( $months( 3 ), '_gcl_au' ), 'cookies' => array( '_gcl' ),
				'urls' => array( 'https://www.googleadservices.com/', 'https://googleads.g.doubleclick.net/', 'https://www.google.com/pagead/', 'https://td.doubleclick.net/' ), 'fields' => array( $id( __( 'Conversion ID', 'snn' ), 'AW-123456789', 'AW-[0-9]{6,14}' ) ),
				'code' => "<script async src=\"https://www.googletagmanager.com/gtag/js?id=%id%\"></script>\n<script>window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments);};gtag('js',new Date());gtag('config','%id%');</script>",
			),
			'google-maps'        => $google + array( 'name' => 'Google Maps', 'kind' => 'functional', 'text' => __( 'Shows maps and directions.', 'snn' ), 'storage' => $keeps( $months( 6 ), 'NID' ), 'urls' => array( 'https://www.google.com/maps', 'https://maps.google.com/', 'https://maps.googleapis.com/', 'https://www.google.de/maps' ), 'cover' => 'map' ),
			'google-fonts'       => $google + array( 'name' => 'Google Fonts', 'kind' => 'functional', 'text' => $letters, 'storage' => $none, 'urls' => array( 'https://fonts.googleapis.com/' ), 'hint' => 'fonts' ),
			'youtube'            => $google + array( 'name' => 'YouTube', 'kind' => 'functional', 'text' => $video, 'storage' => $keeps( $months( 6 ), 'VISITOR_INFO1_LIVE' ), 'urls' => array( 'https://www.youtube.com/embed', 'https://www.youtube-nocookie.com/embed', 'https://www.youtube.com/iframe_api', 'https://youtube.com/embed' ), 'cover' => 'video' ),
			'vimeo'              => array( 'name' => 'Vimeo', 'kind' => 'functional', 'text' => $video, 'provider' => 'Vimeo.com, Inc., New York', 'country' => __( 'USA', 'snn' ), 'storage' => $keeps( $years( 2 ), 'vuid' ), 'policy' => 'https://vimeo.com/privacy', 'urls' => array( 'https://player.vimeo.com/' ), 'cover' => 'video' ),
			'recaptcha'          => $google + array( 'name' => 'Google reCAPTCHA', 'kind' => 'functional', 'text' => __( 'Protects forms from robots.', 'snn' ), 'storage' => $keeps( $months( 6 ), '_GRECAPTCHA' ), 'urls' => array( 'https://www.google.com/recaptcha', 'https://www.gstatic.com/recaptcha', 'https://www.recaptcha.net/' ) ),
			'turnstile'          => array( 'name' => 'Cloudflare Turnstile', 'kind' => 'necessary', 'text' => __( 'Protects forms from robots.', 'snn' ), 'provider' => 'Cloudflare, Inc., San Francisco', 'country' => __( 'USA', 'snn' ), 'storage' => $none, 'policy' => 'https://www.cloudflare.com/privacypolicy/', 'urls' => array( 'https://challenges.cloudflare.com/' ) ),
			'cloudflare'         => array( 'name' => 'Cloudflare Web Analytics', 'kind' => 'statistics', 'text' => __( 'Counts visits without recognising visitors.', 'snn' ), 'provider' => 'Cloudflare, Inc., San Francisco', 'country' => __( 'USA', 'snn' ), 'storage' => $none, 'policy' => 'https://www.cloudflare.com/privacypolicy/', 'urls' => array( 'https://static.cloudflareinsights.com/' ) ),
			'meta-pixel'         => $meta + array(
				'name' => 'Meta Pixel', 'kind' => 'marketing', 'text' => $ads, 'storage' => $keeps( $months( 3 ), '_fbp' ), 'cookies' => array( '_fbp', '_fbc' ), 'urls' => array( 'https://connect.facebook.net/', 'https://www.facebook.com/tr' ), 'fields' => array( $id( __( 'Pixel ID', 'snn' ), '123456789012345', '[0-9]{8,20}' ) ),
				'code' => "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','%id%');fbq('track','PageView');</script>",
			),
			'facebook'           => $meta + array( 'name' => 'Facebook', 'kind' => 'functional', 'text' => __( 'Shows posts and buttons from Facebook.', 'snn' ), 'storage' => $keeps( $months( 3 ), 'fr' ), 'urls' => array( 'https://www.facebook.com/plugins' ) ),
			'instagram'          => $meta + array( 'name' => 'Instagram', 'kind' => 'functional', 'text' => __( 'Shows posts from Instagram.', 'snn' ), 'storage' => $keeps( $years( 1 ), 'mid, ig_did' ), 'urls' => array( 'https://www.instagram.com/', 'https://platform.instagram.com/' ) ),
			'clarity'            => $ms + array(
				'name' => 'Microsoft Clarity', 'kind' => 'statistics', 'text' => __( 'Shows where visitors click and scroll, so that we can improve the pages.', 'snn' ), 'storage' => $keeps( $years( 1 ), '_clck, _clsk' ), 'cookies' => array( '_clck', '_clsk' ), 'urls' => array( 'https://www.clarity.ms/' ), 'fields' => array( $id( __( 'Project ID', 'snn' ), 'ab12cd34ef', '[a-z0-9]{6,14}' ) ),
				'code' => "<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,'clarity','script','%id%');</script>",
			),
			'microsoft-ads'      => $ms + array( 'name' => 'Microsoft Advertising', 'kind' => 'marketing', 'text' => $ads, 'storage' => $keeps( $months( 13 ), '_uetvid, _uetsid' ), 'cookies' => array( '_uet' ), 'urls' => array( 'https://bat.bing.com/', 'https://bat.bing.net/' ) ),
			'matomo'             => array(
				'name' => 'Matomo', 'kind' => 'statistics', 'text' => __( 'Counts visits and shows which pages are read. The data stays on our own server.', 'snn' ), 'provider' => __( 'This website', 'snn' ), 'country' => '', 'storage' => $keeps( $months( 13 ), '_pk_id, _pk_ses' ), 'policy' => '', 'cookies' => array( '_pk_' ), 'urls' => array(),
				'fields' => array( $id( __( 'Address of Matomo', 'snn' ), 'https://stats.example.com/', 'https://[a-z0-9.-]+(/[a-z0-9._/-]*)?', 'url' ), $id( __( 'Site ID', 'snn' ), '1', '[0-9]{1,6}' ) ),
				'code' => "<script>var _paq=window._paq=window._paq||[];_paq.push(['trackPageView']);_paq.push(['enableLinkTracking']);(function(){var u='%url%';_paq.push(['setTrackerUrl',u+'matomo.php']);_paq.push(['setSiteId','%id%']);var d=document,g=d.createElement('script');g.async=true;g.src=u+'matomo.js';d.head.appendChild(g);})();</script>",
			),
			'plausible'          => array( 'name' => 'Plausible', 'kind' => 'statistics', 'text' => __( 'Counts visits without recognising visitors.', 'snn' ), 'provider' => 'Plausible Insights OÜ, Tartu', 'country' => __( 'EU', 'snn' ), 'storage' => $none, 'policy' => 'https://plausible.io/privacy', 'urls' => array( 'https://plausible.io/' ) ),
			'hotjar'             => array( 'name' => 'Hotjar', 'kind' => 'statistics', 'text' => __( 'Shows where visitors click and scroll, so that we can improve the pages.', 'snn' ), 'provider' => "Hotjar Ltd., St Julian's", 'country' => __( 'EU', 'snn' ), 'storage' => $keeps( $years( 1 ), '_hjSessionUser' ), 'cookies' => array( '_hj' ), 'policy' => 'https://www.hotjar.com/legal/policies/privacy/', 'urls' => array( 'https://static.hotjar.com/', 'https://script.hotjar.com/' ) ),
			'linkedin'           => array( 'name' => 'LinkedIn Insight', 'kind' => 'marketing', 'text' => $ads, 'provider' => 'LinkedIn Ireland Unlimited Company, Dublin', 'country' => __( 'Ireland, USA', 'snn' ), 'storage' => $keeps( $years( 1 ), 'bcookie, li_sugr' ), 'cookies' => array( 'li_' ), 'policy' => 'https://www.linkedin.com/legal/privacy-policy', 'urls' => array( 'https://snap.licdn.com/', 'https://px.ads.linkedin.com/' ) ),
			'tiktok-pixel'       => array( 'name' => 'TikTok Pixel', 'kind' => 'marketing', 'text' => $ads, 'provider' => 'TikTok Technology Ltd., Dublin', 'country' => __( 'Ireland, USA, China', 'snn' ), 'storage' => $keeps( $months( 13 ), '_ttp' ), 'cookies' => array( '_ttp', '_tt_' ), 'policy' => 'https://www.tiktok.com/legal/privacy-policy', 'urls' => array( 'https://analytics.tiktok.com/' ) ),
			'tiktok'             => array( 'name' => 'TikTok', 'kind' => 'functional', 'text' => $video, 'provider' => 'TikTok Technology Ltd., Dublin', 'country' => __( 'Ireland, USA, China', 'snn' ), 'storage' => $keeps( $years( 1 ), 'ttwid' ), 'policy' => 'https://www.tiktok.com/legal/privacy-policy', 'urls' => array( 'https://www.tiktok.com/embed', 'https://www.tiktok.com/player' ), 'cover' => 'video' ),
			'pinterest'          => array( 'name' => 'Pinterest', 'kind' => 'marketing', 'text' => $ads, 'provider' => 'Pinterest Europe Ltd., Dublin', 'country' => __( 'Ireland, USA', 'snn' ), 'storage' => $keeps( $years( 1 ), '_pin_unauth' ), 'cookies' => array( '_pin_' ), 'policy' => 'https://policy.pinterest.com/privacy-policy', 'urls' => array( 'https://s.pinimg.com/', 'https://ct.pinterest.com/', 'https://assets.pinterest.com/' ) ),
			'x'                  => array( 'name' => 'X (Twitter)', 'kind' => 'functional', 'text' => __( 'Shows posts from X.', 'snn' ), 'provider' => 'X Internet Unlimited Company, Dublin', 'country' => __( 'Ireland, USA', 'snn' ), 'storage' => $keeps( $years( 1 ), 'guest_id' ), 'policy' => 'https://x.com/privacy', 'urls' => array( 'https://platform.twitter.com/', 'https://platform.x.com/' ) ),
			'hubspot'            => array( 'name' => 'HubSpot', 'kind' => 'marketing', 'text' => __( 'Connects forms and visits with our customer records.', 'snn' ), 'provider' => 'HubSpot, Inc., Cambridge (USA)', 'country' => __( 'EU, USA', 'snn' ), 'storage' => $keeps( $months( 6 ), 'hubspotutk' ), 'cookies' => array( '__hs', 'hubspotutk' ), 'policy' => 'https://legal.hubspot.com/privacy-policy', 'urls' => array( 'https://js.hs-scripts.com/', 'https://js-eu1.hs-scripts.com/', 'https://js.hsforms.net/', 'https://js-eu1.hsforms.net/' ) ),
			'calendly'           => array( 'name' => 'Calendly', 'kind' => 'functional', 'text' => __( 'Lets you book appointments.', 'snn' ), 'provider' => 'Calendly LLC, Atlanta', 'country' => __( 'USA', 'snn' ), 'storage' => $keeps( $years( 1 ), '__cf_bm, _calendly_session' ), 'policy' => 'https://calendly.com/legal/privacy-notice', 'urls' => array( 'https://assets.calendly.com/', 'https://calendly.com/' ) ),
			'trustpilot'         => array( 'name' => 'Trustpilot', 'kind' => 'functional', 'text' => __( 'Shows reviews of our customers.', 'snn' ), 'provider' => 'Trustpilot A/S, Copenhagen', 'country' => __( 'EU', 'snn' ), 'storage' => $none, 'policy' => 'https://legal.trustpilot.com/for-everyone/website-privacy-policy', 'urls' => array( 'https://widget.trustpilot.com/' ) ),
			'typeform'           => array( 'name' => 'Typeform', 'kind' => 'functional', 'text' => __( 'Shows forms and surveys.', 'snn' ), 'provider' => 'Typeform SL, Barcelona', 'country' => __( 'EU, USA', 'snn' ), 'storage' => $keeps( $years( 1 ), 'attribution_user_id' ), 'policy' => 'https://www.typeform.com/privacy-policy', 'urls' => array( 'https://embed.typeform.com/', 'https://form.typeform.com/' ) ),
			'spotify'            => array( 'name' => 'Spotify', 'kind' => 'functional', 'text' => __( 'Plays music and podcasts on this website.', 'snn' ), 'provider' => 'Spotify AB, Stockholm', 'country' => __( 'EU, USA', 'snn' ), 'storage' => $keeps( $years( 1 ), 'sp_t' ), 'policy' => 'https://www.spotify.com/legal/privacy-policy/', 'urls' => array( 'https://open.spotify.com/' ), 'cover' => 'audio' ),
			'soundcloud'         => array( 'name' => 'SoundCloud', 'kind' => 'functional', 'text' => __( 'Plays music and podcasts on this website.', 'snn' ), 'provider' => 'SoundCloud Global Ltd. & Co. KG, Berlin', 'country' => __( 'Germany, USA', 'snn' ), 'storage' => $keeps( $years( 1 ), 'sc_anonymous_id' ), 'policy' => 'https://soundcloud.com/pages/privacy', 'urls' => array( 'https://w.soundcloud.com/' ), 'cover' => 'audio' ),
			'openstreetmap'      => array( 'name' => 'OpenStreetMap', 'kind' => 'functional', 'text' => __( 'Shows maps and directions.', 'snn' ), 'provider' => 'OpenStreetMap Foundation, Cambridge', 'country' => __( 'United Kingdom', 'snn' ), 'storage' => $none, 'policy' => 'https://osmfoundation.org/wiki/Privacy_Policy', 'urls' => array( 'https://www.openstreetmap.org/', 'https://tile.openstreetmap.org/' ), 'cover' => 'map' ),
			'adobe-fonts'        => array( 'name' => 'Adobe Fonts', 'kind' => 'functional', 'text' => $letters, 'provider' => 'Adobe Systems Software Ireland Ltd., Dublin', 'country' => __( 'Ireland, USA', 'snn' ), 'storage' => $none, 'policy' => 'https://www.adobe.com/privacy/policy.html', 'urls' => array( 'https://use.typekit.net/', 'https://p.typekit.net/' ), 'hint' => 'fonts' ),
			'font-awesome'       => array( 'name' => 'Font Awesome', 'kind' => 'functional', 'text' => __( 'Loads the icons of this website from an outside server.', 'snn' ), 'provider' => 'Fonticons, Inc., Bentonville', 'country' => __( 'USA', 'snn' ), 'storage' => $none, 'policy' => 'https://fontawesome.com/privacy', 'urls' => array( 'https://kit.fontawesome.com/', 'https://use.fontawesome.com/', 'https://ka-f.fontawesome.com/', 'https://ka-p.fontawesome.com/' ), 'hint' => 'fonts' ),
			'gravatar'           => array( 'name' => 'Gravatar', 'kind' => 'functional', 'text' => __( 'Shows profile pictures of people who comment.', 'snn' ), 'provider' => 'Automattic Inc., San Francisco', 'country' => __( 'USA', 'snn' ), 'storage' => $none, 'policy' => 'https://automattic.com/privacy/', 'urls' => array( 'https://secure.gravatar.com/', 'https://www.gravatar.com/', 'https://0.gravatar.com/', 'https://1.gravatar.com/', 'https://2.gravatar.com/' ), 'hint' => 'gravatar' ),
			'tawk'               => array( 'name' => 'tawk.to', 'kind' => 'functional', 'text' => __( 'Shows a chat for your questions.', 'snn' ), 'provider' => 'tawk.to inc., Las Vegas', 'country' => __( 'USA', 'snn' ), 'storage' => $keeps( $months( 6 ), 'twk_uuid' ), 'cookies' => array( 'twk_' ), 'policy' => 'https://www.tawk.to/privacy-policy/', 'urls' => array( 'https://embed.tawk.to/' ) ),
		);
		self::$all[ $locale ] = apply_filters( 'snn_cookie_services', $list );
		return self::$all[ $locale ];
	}

	/** A ready service with every part there, or null. */
	public static function get( $key ) {
		$one = self::all()[ (string) $key ] ?? null;
		return $one ? $one + array( 'kind' => 'functional', 'text' => '', 'provider' => '', 'country' => '', 'storage' => '', 'policy' => '', 'urls' => array(), 'fields' => array(), 'code' => '', 'cookies' => array(), 'pos' => 'head', 'cover' => '', 'hint' => '' ) : null;
	}

	/** A saved service with the parts of its ready entry filled in: texts, addresses and code. */
	public static function full( $s ) {
		$s     = (array) $s + array( 'id' => '', 'ready' => '', 'kind' => 'functional', 'name' => '', 'text' => '', 'provider' => '', 'country' => '', 'storage' => '', 'policy' => '', 'code' => '', 'pos' => 'body_bottom', 'urls' => array(), 'ref' => array(), 'cookies' => array(), 'cover' => '' );
		$ready = self::get( $s['ready'] );
		if ( $ready ) {
			foreach ( array( 'name', 'text', 'provider', 'country', 'storage', 'policy' ) as $part ) {
				$s[ $part ] = '' !== (string) $s[ $part ] ? $s[ $part ] : $ready[ $part ];
			}
			$s['urls']    = array_values( array_unique( array_merge( $ready['urls'], (array) $s['urls'] ) ) );
			$s['cookies'] = $ready['cookies'];
			$s['cover']   = $ready['cover'];
			if ( '' !== $ready['code'] ) {
				$s['pos']  = $ready['pos'];
				$s['code'] = $ready['code'];
				foreach ( $ready['fields'] as $f ) {
					$value = (string) ( $s['ref'][ $f['id'] ] ?? '' );
					if ( '' === $value ) {
						$s['code'] = ''; // Nothing entered: only its addresses wait, for a code that stands somewhere else.
						break;
					}
					$value     = 'url' === $f['id'] ? trailingslashit( $value ) : $value;
					$s['code'] = str_replace( '%' . $f['id'] . '%', $value, $s['code'] );
				}
			}
		}
		return $s;
	}

	/** The ready service an address belongs to, or ''. */
	public static function of( $url ) {
		$plain = fn( $u ) => preg_replace( '~^(https?:)?//(www\.)?~i', '', (string) $u );
		$url   = $plain( $url );
		$url   = preg_replace( '~^fonts\.gstatic\.com~i', 'fonts.googleapis.com', $url );
		$best  = '';
		$long  = 0;
		foreach ( self::all() as $key => $s ) {
			foreach ( $s['urls'] as $want ) {
				$want = $plain( $want );
				if ( 0 === stripos( $url, $want ) && strlen( $want ) > $long ) {
					$best = $key;
					$long = strlen( $want );
				}
			}
		}
		if ( 'google-analytics' === $best && preg_match( '~[?&]id=AW-~', $url ) ) {
			return 'google-ads';
		}
		if ( '' === $best ) {
			$host = '.' . strtolower( preg_split( '~[/?#:]~', $url )[0] );
			foreach ( self::SERVERS as $key => $servers ) {
				foreach ( $servers as $server ) {
					if ( str_ends_with( $host, '.' . $server ) ) {
						return $key;
					}
				}
			}
		}
		return $best;
	}

	/** Whether code the owner pasted belongs to a ready service: it names one of its addresses. */
	public static function in_code( $code, $key ) {
		foreach ( self::get( $key )['urls'] ?? array() as $url ) {
			if ( false !== stripos( (string) $code, preg_replace( '~^https?:~', '', $url ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** The ready service a cookie belongs to, or ''. */
	public static function of_cookie( $name ) {
		foreach ( self::all() as $key => $s ) {
			foreach ( $s['cookies'] ?? array() as $start ) {
				if ( 0 === strpos( $name, $start ) ) {
					return $key;
				}
			}
		}
		return '';
	}
}

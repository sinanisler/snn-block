<?php
/**
 * How the cookie banner looks: its HTML and its CSS, for the website and for the preview in the settings. Both buttons
 * always look the same: refusing is as easy as accepting. Every colour comes from four values (background, text, button,
 * button text); the softer ones are mixed from them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Cookie_Look {

	/** Small line drawings, in the colour of the text around them. */
	private static function icon( $name ) {
		$paths = array(
			'cookie' => '<path d="M20.9 11.2a4 4 0 0 1-4.4-4.1 4 4 0 0 1-4.1-4A9 9 0 1 0 20.9 11.2Z"/><path d="M8.6 9.4h.01M13 13.2h.01M8.4 14.6h.01M13.2 17.4h.01"/>',
			'back'   => '<path d="M15 5l-7 7 7 7"/>',
		);
		return '<svg class="snn-cb-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/** One sentence for each kind. */
	private static function about( $kind ) {
		$texts = array(
			'necessary'  => __( 'The website needs them to work. Always on.', 'snn' ),
			'functional' => __( 'Videos, maps and other content from outside.', 'snn' ),
			'statistics' => __( 'Show us which pages are read, so that we can improve them.', 'snn' ),
			'marketing'  => __( 'Show whether our adverts work.', 'snn' ),
		);
		return $texts[ $kind ];
	}

	public static function text( array $s, $name ) {
		$own = trim( (string) ( $s['texts'][ $name ] ?? '' ) );
		if ( '' !== $own ) {
			return $own;
		}
		$defaults = array(
			'title'  => __( 'Your choice about cookies', 'snn' ),
			'accept' => __( 'Accept all', 'snn' ),
			'deny'   => __( 'Deny', 'snn' ),
			'choose' => __( 'Choose myself', 'snn' ),
			'save'   => __( 'Save my choice', 'snn' ),
			'link'   => __( 'Cookie settings', 'snn' ),
		);
		return $defaults[ $name ] ?? '';
	}

	/** Imprint and privacy policy: array( label, address ) for those that exist. */
	public static function legal( array $s ) {
		$out = array();
		foreach ( self::legal_pages( $s ) as $name => $id ) {
			if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
				$out[] = array( 'imprint' === $name ? __( 'Imprint', 'snn' ) : __( 'Privacy', 'snn' ), get_permalink( $id ) );
			}
		}
		return $out;
	}

	/** The pages: chosen, or found by WordPress's own setting and the usual addresses. -1 is "none". */
	public static function legal_pages( array $s ) {
		$find = function ( array $slugs ) {
			foreach ( $slugs as $slug ) {
				$page = get_page_by_path( $slug );
				if ( $page && 'publish' === $page->post_status ) {
					return $page->ID;
				}
			}
			return 0;
		};
		$privacy = (int) $s['privacy'];
		if ( ! $privacy ) {
			$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
			$privacy = $privacy && 'publish' === get_post_status( $privacy ) ? $privacy : $find( array( 'datenschutz', 'datenschutzerklaerung', 'privacy-policy', 'privacy' ) );
		}
		return array( 'imprint' => (int) $s['imprint'] ? (int) $s['imprint'] : $find( array( 'impressum', 'imprint', 'legal-notice' ) ), 'privacy' => $privacy );
	}

	/** The banner. $items: every service as SNN_Cookie_Consent::items() gives it. */
	public static function banner( array $s, array $items, $legal_page = false ) {
		$look    = $s['look'];
		$groups  = array();
		foreach ( $items as $item ) {
			$groups[ $item['kind'] ][ $item['k'] ] = $item;
		}
		$choice  = (bool) array_diff( array_keys( $groups ), array( 'necessary' ) );
		// On the imprint and the privacy policy the page stays readable: a card without an overlay.
		$layout  = $legal_page && in_array( $look['layout'], array( 'modal', 'panel' ), true ) ? 'box' : $look['layout'];
		$overlay = $look['overlay'] && ! $legal_page;
		$legal   = '' !== $s['texts']['legal'] ? '<div class="snn-legal-text">' . $s['texts']['legal'] . '</div>' : '';
		if ( '' === $legal ) {
			foreach ( self::legal( $s ) as $link ) {
				$legal .= sprintf( '<a href="%s">%s</a>', esc_url( $link[1] ), esc_html( $link[0] ) );
			}
			$legal = '' !== $legal ? '<nav class="snn-legal-text" aria-label="' . esc_attr__( 'Legal pages', 'snn' ) . '">' . $legal . '</nav>' : '';
		}
		$button = fn( $class, $name ) => sprintf( '<button type="button" class="snn-button %s">%s</button>', $class, esc_html( $choice || 'accept' !== $name || '' !== trim( $s['texts']['accept'] ) ? self::text( $s, $name ) : __( 'OK', 'snn' ) ) );
		ob_start();
		if ( $overlay ) {
			echo '<div id="snn-cookie-overlay" class="snn-cookie-overlay" hidden></div>';
		}
		?>
		<div id="snn-cookie-banner" class="snn-cookie-banner snn-layout-<?php echo esc_attr( "$layout is-{$look['side']} is-{$look['edge']}" ); ?>" role="dialog" aria-labelledby="snn-cookie-title" aria-describedby="snn-cookie-text"<?php echo $overlay ? ' aria-modal="true"' : ''; ?> tabindex="-1" hidden>
			<div class="snn-cb-first">
				<div class="snn-cb-say">
					<div class="snn-cb-head"><?php echo $look['icon'] ? self::icon( 'cookie' ) : ''; // phpcs:ignore ?><div id="snn-cookie-title" class="snn-preferences-title"><?php echo esc_html( self::text( $s, 'title' ) ); ?></div></div>
					<div id="snn-cookie-text" class="snn-banner-text"><?php echo SNN_Cookie_Consent::first_text( $s, $items ); // phpcs:ignore -- cleaned when saved ?></div>
				</div>
				<div class="snn-cb-do">
					<div class="snn-banner-buttons<?php echo $choice ? '' : ' is-one'; ?>"><?php echo $button( 'snn-accept', 'accept' ) . ( $choice ? $button( 'snn-deny', 'deny' ) : '' ); // phpcs:ignore ?></div>
				</div>
				<div class="snn-cb-foot">
					<?php if ( $choice ) : ?>
						<button type="button" class="snn-cb-text snn-preferences" aria-expanded="false" aria-controls="snn-cookie-services"><?php echo esc_html( self::text( $s, 'choose' ) ); ?></button>
					<?php endif; ?>
					<?php echo $legal; // phpcs:ignore ?>
				</div>
			</div>
			<?php if ( $choice ) : ?>
			<div class="snn-cb-choose" id="snn-cookie-services">
				<div class="snn-cb-head"><button type="button" class="snn-cb-back" aria-label="<?php esc_attr_e( 'Back', 'snn' ); ?>"><?php echo self::icon( 'back' ); // phpcs:ignore ?></button><div class="snn-preferences-title"><?php esc_html_e( 'What may we use?', 'snn' ); ?></div></div>
				<div class="snn-preferences-content">
					<?php
					foreach ( SNN_Cookie_Settings::kinds() as $kind => $label ) {
						if ( 'necessary' === $kind || ! empty( $groups[ $kind ] ) ) {
							self::kind( $kind, $label, $groups[ $kind ] ?? array(), $s );
						}
					}
					?>
				</div>
				<div class="snn-banner-buttons"><?php echo $button( 'snn-save', 'save' ) . $button( 'snn-deny', 'deny' ); // phpcs:ignore ?></div>
			</div>
			<?php endif; ?>
		</div>
		<?php
		if ( 'none' !== $look['link'] ) {
			$icon = 0 === strpos( $look['link'], 'icon' );
			printf(
				'<button type="button" id="snn-cookie-link" class="snn-cookie-change snn-cookie-link%s%s"%s hidden>%s</button>',
				$icon ? ' is-icon' : '',
				false !== strpos( $look['link'], 'right' ) ? ' is-right' : '',
				$icon ? ' aria-label="' . esc_attr( self::text( $s, 'link' ) ) . '" title="' . esc_attr( self::text( $s, 'link' ) ) . '"' : '',
				$icon ? self::icon( 'cookie' ) : esc_html( self::text( $s, 'link' ) ) // phpcs:ignore
			);
		}
		return ob_get_clean();
	}

	/** One kind with its switch; inside, what each service does with the data. Several services can be chosen one by one. */
	private static function kind( $kind, $label, array $items, array $s ) {
		$always = 'necessary' === $kind;
		if ( $always ) {
			/* translators: %d: months */
			$items = array( array( 'k' => '', 'name' => __( 'This website', 'snn' ), 'text' => __( 'Remembers your choice about cookies.', 'snn' ), 'provider' => '', 'country' => '', 'policy' => '', 'storage' => sprintf( _n( 'Up to %d month (snn_consent)', 'Up to %d months (snn_consent)', max( $s['yes'], $s['no'] ), 'snn' ), max( $s['yes'], $s['no'] ) ) ) ) + $items;
		}
		$single = ! $always && count( $items ) > 1;
		$id     = 'snn-kind-' . $kind;
		$names  = array_filter( array_column( $items, 'name' ), 'strlen' );
		?>
		<div class="snn-cb-kind">
			<label class="snn-switch-row">
				<span class="snn-cb-label"><strong id="<?php echo esc_attr( $id ); ?>" class="snn-service-kind"><?php echo esc_html( $label ); ?></strong> <span id="<?php echo esc_attr( $id ); ?>-text"><?php echo esc_html( self::about( $kind ) ); ?></span></span>
				<span class="snn-switch"><input type="checkbox" role="switch" class="snn-kind-toggle" aria-labelledby="<?php echo esc_attr( $id ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-text" data-kind="<?php echo esc_attr( $kind ); ?>" data-keys="<?php echo esc_attr( implode( ' ', array_filter( array_column( $items, 'k' ) ) ) ); ?>"<?php echo $always ? ' checked disabled' : ''; ?>><span class="snn-slider"></span></span>
			</label>
			<details class="snn-cb-more">
				<summary><span><?php echo esc_html( implode( ', ', $names ) ); ?></span></summary>
				<ul class="snn-services-list">
					<?php foreach ( $items as $item ) : ?>
						<li class="snn-service-item">
							<?php if ( $single ) : ?>
								<label class="snn-switch-row"><strong class="snn-service-name"><?php echo esc_html( $item['name'] ); ?></strong><span class="snn-switch is-small"><input type="checkbox" role="switch" class="snn-service-toggle" data-key="<?php echo esc_attr( $item['k'] ); ?>"><span class="snn-slider"></span></span></label>
							<?php else : ?>
								<strong class="snn-service-name"><?php echo esc_html( $item['name'] ); ?></strong>
							<?php endif; ?>
							<?php echo self::facts( $item ); // phpcs:ignore ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
		</div>
		<?php
	}

	/** Purpose, provider, storage time, country and policy of a service. */
	private static function facts( array $item ) {
		$out  = '' !== trim( (string) $item['text'] ) ? '<p class="snn-service-description-text">' . esc_html( $item['text'] ) . '</p>' : '';
		$rows = '';
		foreach ( array( 'provider' => __( 'Provider', 'snn' ), 'storage' => __( 'Stored', 'snn' ), 'country' => __( 'Country', 'snn' ) ) as $part => $label ) {
			if ( '' !== trim( (string) ( $item[ $part ] ?? '' ) ) ) {
				$rows .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $item[ $part ] ) . '</dd></div>';
			}
		}
		$out .= '' !== $rows ? '<dl>' . $rows . '</dl>' : '';
		if ( ! empty( $item['policy'] ) ) {
			/* translators: %s: name of a service */
			$out .= sprintf( '<a class="snn-cb-policy" href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( $item['policy'] ), esc_html( sprintf( __( 'Privacy policy: %s', 'snn' ), $item['name'] ) ) );
		}
		return $out;
	}

	private static function rgba( $hex, $alpha ) {
		return $alpha >= 1 ? $hex : sprintf( 'rgba(%d,%d,%d,%s)', hexdec( substr( $hex, 1, 2 ) ), hexdec( substr( $hex, 3, 2 ) ), hexdec( substr( $hex, 5, 2 ) ), round( $alpha, 2 ) );
	}

	/** A softer tone: $share of the text on the background, still readable. */
	private static function mix( $text, $bg, $share ) {
		$out = '#';
		foreach ( array( 1, 3, 5 ) as $i ) {
			$out .= str_pad( dechex( (int) round( hexdec( substr( $text, $i, 2 ) ) * $share + hexdec( substr( $bg, $i, 2 ) ) * ( 1 - $share ) ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/** The background as it looks at worst: a see-through one over a page of the opposite brightness. */
	public static function worst( array $look ) {
		$under = SNN_Cookie_Settings::contrast( $look['text'], '#ffffff' ) < SNN_Cookie_Settings::contrast( $look['text'], '#000000' ) ? '#ffffff' : '#000000';
		return self::mix( $look['bg'], $under, min( 1, (float) $look['opacity'] ) );
	}

	/** The colour of longer text. */
	public static function soft( array $look ) {
		$bg = self::worst( $look );
		foreach ( array( 0.68, 0.76, 0.84, 0.92 ) as $share ) {
			$soft = self::mix( $look['text'], $look['bg'], $share );
			if ( SNN_Cookie_Settings::contrast( $soft, $bg ) >= 4.6 ) {
				return $soft;
			}
		}
		return $look['text'];
	}

	public static function css( array $look ) {
		$shadow = array( 'none' => 'none', 'soft' => '0 1px 2px rgba(10,12,20,.06),0 12px 40px -8px rgba(10,12,20,.22)', 'strong' => '0 2px 6px rgba(10,12,20,.12),0 28px 70px -10px rgba(10,12,20,.42)' );
		$line   = self::rgba( $look['text'], 0.16 );
		$vars   = array(
			'bg'     => self::rgba( $look['bg'], (float) $look['opacity'] ),
			'solid'  => $look['bg'],
			'text'   => $look['text'],
			'soft'   => self::soft( $look ),
			'line'   => $line,
			'field'  => self::rgba( $look['text'], 0.06 ),
			// The switch off must be seen (3:1), on it takes the button's colour.
			'off'    => self::mix( $look['text'], $look['bg'], 0.55 ),
			'accent' => $look['accent'],
			'on'     => $look['on'],
			'r'      => (int) $look['radius'] . 'px',
			'br'     => (int) $look['button_radius'] . 'px',
			'w'      => (int) $look['width'] . 'px',
			'shadow' => $shadow[ $look['shadow'] ] ?? 'none',
			'edge'   => $look['border'] ? '1px solid ' . $line : '0 solid transparent',
			'blur'   => $look['blur'] ? 'blur(' . (int) $look['blur'] . 'px) saturate(1.5)' : 'none',
		);
		$css = '.snn-cookie-banner,.snn-cookie-link,.snn-frame-cover{';
		foreach ( $vars as $name => $value ) {
			$css .= '--c-' . $name . ':' . $value . ';';
		}
		return $css . '}' . self::RULES;
	}

	const RULES = <<<'CSS'
.snn-cookie-banner[hidden],.snn-cookie-overlay[hidden],.snn-cookie-link[hidden]{display:none!important}
.snn-cookie-overlay{position:fixed;inset:0;z-index:99998;background:rgba(12,14,22,.5);-webkit-backdrop-filter:blur(3px);backdrop-filter:blur(3px);animation:snn-cb-fade .25s both}
.snn-cookie-banner{position:fixed;z-index:99999;box-sizing:border-box;width:var(--c-w);max-width:calc(100vw - 32px);max-height:calc(100vh - 32px);max-height:calc(100dvh - 32px);display:flex;flex-direction:column;overflow:hidden;background:var(--c-bg);-webkit-backdrop-filter:var(--c-blur);backdrop-filter:var(--c-blur);color:var(--c-text);border:var(--c-edge);border-radius:var(--c-r);box-shadow:var(--c-shadow);font-family:inherit;font-size:15px;font-weight:400;line-height:1.5;letter-spacing:normal;text-align:start;text-transform:none;outline:0;animation:snn-cb-in .35s cubic-bezier(.2,.8,.2,1) both}
.snn-cookie-banner *,.snn-frame-cover *,.snn-cookie-link{box-sizing:border-box}
.snn-cookie-banner button,.snn-frame-cover button{all:unset;box-sizing:border-box;cursor:pointer;font:inherit}
.snn-cookie-banner p,.snn-cookie-banner ul,.snn-cookie-banner dl,.snn-cookie-banner dd{margin:0;padding:0;list-style:none;font-size:inherit;line-height:inherit;color:inherit}
.snn-cookie-banner a{color:inherit;font-size:inherit;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px;text-decoration-color:var(--c-line)}.snn-cookie-banner a:hover{text-decoration-color:currentColor}
.snn-cookie-banner svg,.snn-cookie-link svg{display:block;flex:none;width:24px;height:24px;margin:0;fill:none}
.snn-cb-first,.snn-cb-choose{display:flex;flex-direction:column;gap:18px;padding:24px;overflow:auto;overscroll-behavior:contain}
.snn-cb-choose{display:none}.snn-cookie-banner.is-open .snn-cb-first{display:none}.snn-cookie-banner.is-open .snn-cb-choose{display:flex;overflow:hidden}
.snn-cb-head{display:flex;align-items:center;gap:10px;margin:0 0 8px}.snn-cb-choose .snn-cb-head{margin:0}
.snn-cookie-banner .snn-preferences-title{margin:0;font-size:18px;font-weight:650;line-height:1.3;letter-spacing:-.01em;color:var(--c-text)}
.snn-banner-text{color:var(--c-soft)}.snn-banner-text p+p{margin-top:8px}.snn-cookie-banner .snn-banner-text strong{color:var(--c-text)}
.snn-banner-buttons{display:grid;grid-template-columns:1fr 1fr;gap:10px;flex:none}.snn-banner-buttons.is-one{grid-template-columns:1fr}
.snn-cookie-banner .snn-button,.snn-frame-cover .snn-button{display:flex;align-items:center;justify-content:center;min-height:46px;padding:10px 18px;background:var(--c-accent);color:var(--c-on);border:1px solid var(--c-accent);border-radius:var(--c-br);font-weight:600;font-size:15px;line-height:1.25;text-align:center;transition:filter .15s,transform .15s}
.snn-cookie-banner .snn-button:hover,.snn-frame-cover .snn-button:hover{filter:brightness(1.12) contrast(.94)}.snn-cookie-banner .snn-button:active,.snn-frame-cover .snn-button:active{transform:scale(.985)}
.snn-cb-foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:6px 18px;font-size:14px;color:var(--c-soft)}
.snn-legal-text{display:flex;flex-wrap:wrap;gap:4px 16px}.snn-legal-text p{margin:0}
.snn-cookie-banner .snn-cb-text{padding:4px 0;color:var(--c-text);font-weight:600;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:4px}
.snn-cookie-banner .snn-cb-back{margin:-6px 0 -6px -8px;padding:6px;border-radius:var(--c-br)}.snn-cookie-banner .snn-cb-back:hover{background:var(--c-field)}
.snn-preferences-content{overflow:auto;overscroll-behavior:contain;min-height:0;margin:0 -24px;padding:0 24px;border-block:1px solid var(--c-line)}
.snn-cb-kind{padding:14px 0}.snn-cb-kind+.snn-cb-kind{border-top:1px solid var(--c-line)}
.snn-cookie-banner .snn-switch-row{display:flex;align-items:center;justify-content:space-between;gap:18px;margin:0;padding:0;cursor:pointer;font:inherit;color:inherit}
.snn-cb-label{color:var(--c-soft);font-size:14px;line-height:1.45}.snn-cookie-banner .snn-service-kind{display:block;margin:0;color:var(--c-text);font-size:15px;font-weight:650}
.snn-switch{position:relative;flex:none;width:44px;height:26px}.snn-switch.is-small{width:36px;height:22px}
.snn-cookie-banner .snn-switch input{-webkit-appearance:none;appearance:none;position:absolute;inset:-9px 0;width:100%;height:calc(100% + 18px);margin:0;opacity:0;cursor:pointer;z-index:1}
.snn-slider{position:absolute;inset:0;background:var(--c-off);border-radius:99px;transition:background .2s;pointer-events:none}
.snn-slider:before{content:"";position:absolute;inset:3px auto 3px 3px;aspect-ratio:1;border-radius:50%;background:var(--c-solid);transition:transform .2s cubic-bezier(.2,.8,.2,1)}
.snn-switch input:checked+.snn-slider{background:var(--c-accent)}.snn-switch input:checked+.snn-slider:before{transform:translateX(18px);background:var(--c-on)}.snn-switch.is-small input:checked+.snn-slider:before{transform:translateX(14px)}
.snn-switch input:indeterminate+.snn-slider{background:var(--c-accent)}.snn-switch input:indeterminate+.snn-slider:before{inset:12px 13px;aspect-ratio:auto;border-radius:2px;background:var(--c-on)}
.snn-cookie-banner .snn-switch input:disabled{cursor:default}.snn-switch input:disabled+.snn-slider{opacity:.45}
.snn-cb-more{margin-top:6px;font-size:14px;color:var(--c-soft)}.snn-cb-more summary{display:flex;align-items:center;gap:8px;padding:4px 0;cursor:pointer;list-style:none}.snn-cb-more summary::-webkit-details-marker{display:none}
.snn-cb-more summary span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.snn-cb-more[open] summary span{white-space:normal}
.snn-cb-more summary:after{content:"";flex:none;width:7px;height:7px;margin:-3px 4px 0 0;border:solid currentColor;border-width:0 1.6px 1.6px 0;transform:rotate(45deg);transition:transform .2s}.snn-cb-more[open] summary:after{transform:translateY(3px) rotate(225deg)}
.snn-service-item{margin-top:8px;padding:12px 14px;background:var(--c-field);border-radius:min(var(--c-r),12px)}.snn-cookie-banner .snn-service-name{color:var(--c-text);font-weight:600}
.snn-service-item dl{display:grid;gap:2px;margin-top:6px!important}.snn-service-item dl div{display:grid;grid-template-columns:5.6em minmax(0,1fr);gap:8px}.snn-cookie-banner dt{font-weight:400;color:var(--c-soft)}.snn-cookie-banner dd{color:var(--c-text);overflow-wrap:anywhere}
.snn-cb-policy{display:inline-block;margin-top:8px}
.snn-layout-box{margin:16px}.snn-layout-box.is-bottom{bottom:0}.snn-layout-box.is-top{top:0}.snn-layout-box.is-left{left:0}.snn-layout-box.is-right{right:0}.snn-layout-box.is-middle.is-bottom,.snn-layout-box.is-middle.is-top,.snn-layout-box.is-middle.is-middle{left:0;right:0;margin-inline:auto}
.snn-layout-box.is-left.is-middle,.snn-layout-box.is-right.is-middle{right:auto;margin-inline:16px;top:0;bottom:0;height:fit-content;margin-block:auto}.snn-layout-box.is-right.is-middle{left:auto;right:0}
.snn-layout-modal{inset:0;margin:auto;height:fit-content}.snn-layout-modal .snn-cb-first{padding:32px}
.snn-layout-panel{top:0;bottom:0;max-height:none;height:100%;border-radius:0;border-block:0;animation-name:snn-cb-side}.snn-layout-panel.is-right,.snn-layout-panel.is-middle{right:0}.snn-layout-panel.is-left{left:0;--c-from:-24px}.snn-layout-panel .snn-cb-first,.snn-layout-panel .snn-cb-choose{flex:1;padding:32px 28px}.snn-layout-panel .snn-cb-say{margin-block:auto}.snn-layout-panel .snn-preferences-content{flex:1;margin:0 -28px;padding:0 28px}.snn-layout-panel .snn-cb-first .snn-banner-buttons{grid-template-columns:1fr}
.snn-layout-bar,.snn-layout-floating_bar{bottom:0}.snn-layout-bar.is-top,.snn-layout-floating_bar.is-top{top:0;bottom:auto}
.snn-layout-bar{left:0;right:0;width:100%;max-width:none;max-height:100dvh;border-radius:0;border-inline:0}.snn-layout-bar .snn-cb-first,.snn-layout-bar .snn-cb-choose{padding-inline:max(24px,calc((100% - 1200px)/2))}.snn-layout-bar .snn-preferences-content{margin:0;padding:0}
.snn-layout-floating_bar{left:0;right:0;margin:16px auto;width:min(var(--c-w),calc(100vw - 32px))}
@media(min-width:769px){.snn-layout-bar .snn-cb-first,.snn-layout-floating_bar .snn-cb-first{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px 40px;align-items:center;padding-block:20px}.snn-layout-bar .snn-cb-do,.snn-layout-floating_bar .snn-cb-do{grid-row:1/3;grid-column:2}.snn-layout-bar .snn-banner-buttons,.snn-layout-floating_bar .snn-banner-buttons{grid-template-columns:auto auto;justify-content:end}.snn-layout-bar .snn-button,.snn-layout-floating_bar .snn-button{min-width:150px;white-space:nowrap}.snn-layout-bar .snn-cb-foot,.snn-layout-floating_bar .snn-cb-foot{justify-content:flex-start}.snn-cookie-banner.is-open.snn-layout-bar .snn-cb-first,.snn-cookie-banner.is-open.snn-layout-floating_bar .snn-cb-first{display:none}.snn-layout-bar .snn-preferences-content,.snn-layout-floating_bar .snn-preferences-content{display:grid;grid-template-columns:1fr 1fr;gap:0 48px;align-content:start}.snn-layout-bar .snn-cb-kind:nth-child(2),.snn-layout-floating_bar .snn-cb-kind:nth-child(2){border-top:0}}
@media(max-width:768px){.snn-cookie-banner:not(.snn-layout-panel){left:8px;right:8px;top:auto;bottom:8px;width:auto;max-width:none;height:auto;margin:0;max-height:calc(100dvh - 16px);font-size:14.5px}.snn-cookie-banner.is-top:not(.snn-layout-panel){top:8px;bottom:auto}.snn-layout-panel{width:100%;max-width:none}.snn-cookie-banner .snn-layout-bar{border-radius:0}.snn-cookie-banner .snn-cb-first,.snn-cookie-banner .snn-cb-choose{padding:18px;gap:14px}.snn-cookie-banner .snn-preferences-content{margin:0 -18px;padding:0 18px}.snn-cookie-banner .snn-button{padding-inline:10px}}
.snn-cookie-link{all:unset;position:fixed;left:14px;bottom:14px;z-index:9997;padding:8px 14px;background:var(--c-solid);color:var(--c-text);border:1px solid var(--c-line);border-radius:var(--c-br);box-shadow:0 2px 10px rgba(10,12,20,.12);font:600 13px/1.3 inherit;font-family:inherit;font-size:13px;cursor:pointer}.snn-cookie-link.is-right{left:auto;right:14px}.snn-cookie-link.is-icon{display:flex;align-items:center;justify-content:center;width:46px;height:46px;padding:0;border-radius:min(var(--c-br),23px)}
.snn-frame-cover{position:relative;box-sizing:border-box;width:100%;max-width:100%;min-height:200px;display:flex;align-items:center;justify-content:center;overflow:hidden;padding:24px;background:#1b1e27 center/cover no-repeat;color:#fff;border-radius:min(var(--c-r),12px);font-size:15px;line-height:1.5;text-align:center}
.snn-frame-cover:before{content:"";position:absolute;inset:0;background:linear-gradient(rgba(12,14,22,.45),rgba(12,14,22,.82))}
.snn-frame-cover.is-map:not(.has-picture){background-color:#2a3a3d;background-image:repeating-linear-gradient(28deg,transparent 0 46px,rgba(255,255,255,.1) 46px 50px),repeating-linear-gradient(-58deg,transparent 0 74px,rgba(255,255,255,.08) 74px 77px)}
.snn-cover-in{position:relative;display:flex;flex-direction:column;align-items:center;gap:12px;max-width:440px}.snn-frame-cover p{margin:0;color:inherit}.snn-frame-cover .snn-cover-title{font-size:17px;font-weight:650;line-height:1.35}
.snn-frame-cover .snn-button{min-height:44px;gap:9px;background:#fff;color:#15171c;border-color:#fff}.snn-frame-cover.is-video .snn-button:before,.snn-frame-cover.is-audio .snn-button:before{content:"";border:solid transparent;border-width:6px 0 6px 10px;border-left-color:currentColor}
.snn-frame-cover .snn-cover-always{padding:4px;font-size:14px;text-decoration:underline;text-underline-offset:3px}.snn-frame-cover.is-small .snn-cover-text{display:none}.snn-frame-cover.is-small{padding:12px}.snn-frame-cover.is-small .snn-cover-in{gap:6px}
.snn-cookie-banner button:focus-visible,.snn-cookie-banner a:focus-visible,.snn-cookie-banner summary:focus-visible,.snn-cookie-link:focus-visible,.snn-switch input:focus-visible+.snn-slider{outline:2px solid var(--c-text);outline-offset:2px;border-radius:min(var(--c-br),6px)}.snn-cookie-banner .snn-button:focus-visible{border-radius:var(--c-br)}.snn-switch input:focus-visible+.snn-slider{border-radius:99px}.snn-frame-cover button:focus-visible{outline:2px solid #fff;outline-offset:3px}
@keyframes snn-cb-in{from{opacity:0;transform:translateY(18px)}}@keyframes snn-cb-side{from{opacity:0;transform:translateX(var(--c-from,24px))}}@keyframes snn-cb-fade{from{opacity:0}}
@media(prefers-reduced-motion:reduce){.snn-cookie-banner,.snn-cookie-overlay{animation:none}.snn-cookie-banner *,.snn-slider:before{transition:none!important}}
@media(forced-colors:active){.snn-cookie-banner,.snn-frame-cover{border:1px solid CanvasText}.snn-cookie-banner .snn-button,.snn-frame-cover .snn-button,.snn-cookie-link{border:1px solid ButtonText}.snn-slider{forced-color-adjust:none;background:Canvas;border:1px solid CanvasText}.snn-slider:before{inset:2px auto 2px 2px;background:CanvasText}.snn-switch input:checked+.snn-slider,.snn-switch input:indeterminate+.snn-slider{background:Highlight;border-color:Highlight}.snn-switch input:checked+.snn-slider:before,.snn-switch input:indeterminate+.snn-slider:before{background:HighlightText}.snn-switch input:disabled+.snn-slider{opacity:1;background:Canvas;border-color:GrayText}.snn-switch input:disabled+.snn-slider:before{background:GrayText}}
CSS;
}

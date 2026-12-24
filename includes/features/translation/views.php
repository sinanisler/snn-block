<?php
/**
 * Two tabs of the Translation screen: the overview (words and progress of the website) and the plugins and themes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Views {

	private static function n( $number ) {
		return number_format_i18n( $number );
	}

	/** "1,204 words". */
	private static function words( $n ) {
		/* translators: %s: number of words */
		return sprintf( _n( '%s word', '%s words', $n, 'snn' ), self::n( $n ) );
	}

	private static function texts( $n ) {
		/* translators: %s: number of texts */
		return sprintf( _n( '%s text', '%s texts', $n, 'snn' ), self::n( $n ) );
	}

	/** Translated words in percent. 100 only when nothing is left, 0 only when nothing is done. */
	public static function percent( array $c ) {
		if ( ! $c['words'] ) {
			return $c['total'] && $c['done'] === $c['total'] ? 100 : 0;
		}
		$p = 100 * $c['words_done'] / $c['words'];
		return $p > 0 && $p < 1 ? 1 : (int) floor( $p );
	}

	/** The progress as one bar: translated, AI drafts, source changed, and what is left as its empty part. */
	public static function bar( array $c, $class = '' ) {
		$parts = array(
			'done'    => array( __( 'Translated', 'snn' ), $c['words_done'] - $c['words_ai'] ),
			'ai'      => array( __( 'To check', 'snn' ), $c['words_ai'] ),
			'changed' => array( __( 'Source changed', 'snn' ), $c['words_changed'] ),
			'new'     => array( __( 'To translate', 'snn' ), $c['words'] - $c['words_done'] - $c['words_changed'] ),
		);
		$html  = '';
		$names = array();
		foreach ( $parts as $id => $part ) {
			if ( $part[1] > 0 ) {
				$tip     = $part[0] . ': ' . self::words( $part[1] ) . ' (' . max( 1, (int) round( 100 * $part[1] / $c['words'] ) ) . '%)';
				$names[] = $tip;
				$html   .= '<b class="is-' . $id . '" style="flex-grow:' . (int) $part[1] . '" data-tip="' . esc_attr( $tip ) . '"></b>';
			}
		}
		return '<span class="snn-tr-parts-bar ' . esc_attr( $class ) . '" role="img" aria-label="' . esc_attr( implode( ', ', $names ) ) . '">' . $html . '</span>';
	}

	private static function legend() {
		$out = '';
		foreach ( array( 'done' => __( 'Translated', 'snn' ), 'ai' => __( 'To check', 'snn' ), 'changed' => __( 'Source changed', 'snn' ), 'new' => __( 'To translate', 'snn' ) ) as $id => $label ) {
			$out .= '<li><i class="is-' . $id . '"></i>' . esc_html( $label ) . '</li>';
		}
		return '<ul class="snn-tr-legend">' . $out . '</ul>';
	}

	private static function stat( $label, $value, $more, $url = '' ) {
		$inner = '<span>' . esc_html( $label ) . '</span><strong>' . esc_html( $value ) . '</strong><em>' . esc_html( $more ) . '</em>';
		echo '' !== $url ? '<a class="snn-tr-stat" href="' . esc_url( $url ) . '">' . $inner . '</a>' : '<div class="snn-tr-stat">' . $inner . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
	}

	private static function type_name( $type ) {
		if ( 'site' === $type ) {
			return __( 'Site name and cookie banner', 'snn' );
		}
		if ( SNN_TR_Lists::is( $type ) ) {
			return SNN_TR_Lists::title( $type );
		}
		$object = get_post_type_object( $type );
		return $object ? $object->labels->name : $type;
	}

	public static function overview() {
		$languages = SNN_TR_Review::mine( SNN_TR_Languages::targets() );
		if ( ! $languages ) {
			echo '<p>' . esc_html__( 'Translation is off. An administrator can switch it on under Settings.', 'snn' ) . '</p>';
			return;
		}
		$lang = isset( $_GET['lang'] ) ? sanitize_key( $_GET['lang'] ) : '';
		$lang = isset( $languages[ $lang ] ) ? $lang : key( $languages );
		$name = $languages[ $lang ][0];
		$all  = SNN_TR_Counts::overview();
		$c    = $all['languages'][ $lang ];
		$left = $c['words'] - $c['words_done'];

		$waiting = SNN_TR_Review::waiting();
		if ( $waiting ) {
			echo '<section class="snn-tr-card snn-tr-waiting"><h2>' . esc_html__( 'Waiting for you', 'snn' ) . '</h2><ul>';
			foreach ( $waiting as $w ) {
				printf(
					'<li><a href="%s"><strong>%s</strong> %s</a><span>%s</span></li>',
					esc_url( SNN_TR_Admin::link( array( 'doc' => $w['doc'], 'lang' => $w['lang'], 'show' => 'asked' === $w['state'] ? 'ai' : 'ask' ) ) ),
					esc_html( SNN_TR_Store::title( $w['doc'] ) ),
					esc_html( $languages[ $w['lang'] ][0] ),
					/* translators: 1: person, 2: day */
					esc_html( sprintf( 'asked' === $w['state'] ? __( '%1$s asks for a check · %2$s', 'snn' ) : __( '%1$s left notes · %2$s', 'snn' ), $w['who'], $w['when'] ) )
				);
			}
			echo '</ul></section>';
		}

		if ( $all['left'] ) {
			echo '<div class="snn-tr-work" data-tr-count><p>' . esc_html(
				/* translators: 1: counted, 2: all */
				sprintf( __( 'Counting the words of your website: %1$s of %2$s', 'snn' ), self::n( $all['posts'] - $all['left'] ), self::n( $all['posts'] ) )
			) . '</p><progress max="' . (int) $all['posts'] . '" value="' . (int) ( $all['posts'] - $all['left'] ) . '"></progress></div>';
		}

		if ( count( $languages ) > 1 ) {
			echo '<nav class="snn-tr-pills" aria-label="' . esc_attr__( 'Language', 'snn' ) . '">';
			foreach ( $languages as $code => $l ) {
				printf( '<a href="%s"%s>%s</a>', esc_url( SNN_TR_Admin::link( array( 'lang' => $code ) ) ), $code === $lang ? ' aria-current="page"' : '', esc_html( $l[0] ) );
			}
			echo '</nav>';
		}

		echo '<div class="snn-tr-stats">';
		/* translators: 1: "1,204 texts", 2: number of pages, posts and other content */
		self::stat( __( 'Words on your website', 'snn' ), self::n( $c['words'] ), sprintf( __( '%1$s in %2$s pages, posts and parts', 'snn' ), self::texts( $c['total'] ), self::n( $c['items'] ) ) );
		/* translators: %s: language */
		self::stat( sprintf( __( 'Translated into %s', 'snn' ), $name ), self::percent( $c ) . '%', self::words( $c['words_done'] ) . ' · ' . self::texts( $c['done'] ) );
		self::stat( __( 'Still to translate', 'snn' ), self::n( $left ), $left ? self::words_label( $left ) . ' · ' . self::texts( $c['total'] - $c['done'] ) : __( 'Everything is translated', 'snn' ) );
		$check = $c['changed'] + $c['ai'];
		self::stat(
			__( 'To check', 'snn' ),
			self::n( $check ),
			/* translators: 1: number of texts, 2: number of drafts */
			$check ? sprintf( __( '%1$s with a changed source · %2$s drafts', 'snn' ), self::n( $c['changed'] ), self::n( $c['ai'] ) ) : __( 'No changed sources or drafts', 'snn' )
		);
		/* translators: 1: published, 2: all */
		self::stat( __( 'Published', 'snn' ), sprintf( __( '%1$s of %2$s', 'snn' ), self::n( $c['online'] ), self::n( $c['items'] ) ), $c['open_items'] ? sprintf( /* translators: %s: number */ __( '%s with unpublished changes', 'snn' ), self::n( $c['open_items'] ) ) : __( 'pages, posts and parts', 'snn' ) );
		echo '</div>';

		echo '<div class="snn-tr-panels"><div>';

		echo '<section class="snn-tr-card"><h2>' . esc_html__( 'Languages', 'snn' ) . '</h2>' . self::legend() . '<table class="snn-tr-chart"><thead><tr><th>' . esc_html__( 'Language', 'snn' ) . '</th><th>' . esc_html__( 'Words', 'snn' ) . '</th><th>' . esc_html__( 'Translated', 'snn' ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $languages as $code => $l ) {
			$sum = $all['languages'][ $code ];
			printf(
				'<tr><th scope="row"><a href="%s">%s</a></th><td>%s</td><td>%d%%</td></tr>',
				esc_url( SNN_TR_Admin::link( array( 'lang' => $code ) ) ),
				esc_html( $l[0] ),
				self::bar( $sum ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped there.
				(int) self::percent( $sum )
			);
		}
		echo '</tbody></table></section>';

		self::content_panel( $all, $lang, $name );
		echo '</div><div>';

		/* translators: %s: language */
		echo '<section class="snn-tr-card"><h2>' . esc_html( sprintf( __( 'Next for %s', 'snn' ), $name ) ) . '</h2>';
		if ( $all['next'][ $lang ] ) {
			echo '<ol class="snn-tr-next">';
			foreach ( $all['next'][ $lang ] as $doc => $todo ) {
				$post  = SNN_TR_Store::post( $doc );
				$state = $todo['changed'] ? sprintf( /* translators: %d: number of texts */ _n( '%d text changed', '%d texts changed', $todo['changed'], 'snn' ), $todo['changed'] ) : ( $post ? get_post_type_object( $post->post_type )->labels->singular_name : __( 'Everywhere', 'snn' ) );
				printf(
					'<li><a href="%s"><strong>%s</strong><span%s>%s</span></a><em>%s</em></li>',
					esc_url( SNN_TR_Admin::link( array( 'doc' => $doc, 'lang' => $lang ) ) ),
					esc_html( SNN_TR_Store::title( $doc ) ),
					$todo['changed'] ? ' class="is-changed"' : '',
					esc_html( $state ),
					esc_html( self::words( $todo['words'] ) )
				);
			}
			echo '</ol>';
		} else {
			echo '<p>' . esc_html( $all['left'] ? __( 'Listed when the words are counted.', 'snn' ) : __( 'Everything is translated.', 'snn' ) ) . '</p>';
		}
		echo '</section>';

		if ( SNN_TR_Bundles::can() ) {
			/* translators: %s: language */
			echo '<section class="snn-tr-card"><h2>' . esc_html( sprintf( __( 'Plugins and themes in %s', 'snn' ), $name ) ) . '</h2>';
			$rows = array();
			$none = 0;
			foreach ( SNN_TR_Bundles::all() as $doc => $b ) {
				$count = $b['active'] ? SNN_TR_Counts::of( $doc, $lang ) : null;
				if ( $count ) {
					$rows[] = array( $b['name'], self::n( $count['total'] ), SNN_TR_Admin::link( array( 'doc' => $doc, 'lang' => $lang ) ), $count );
				} else {
					$none += (int) $b['active'];
				}
			}
			if ( $rows ) {
				self::rows( array_slice( $rows, 0, 8 ), __( 'Texts', 'snn' ) );
			}
			if ( $none ) {
				/* translators: %d: number of plugins and themes */
				echo '<p>' . esc_html( sprintf( _n( '%d active plugin or theme is not scanned yet.', '%d active plugins and themes are not scanned yet.', $none, 'snn' ), $none ) ) . ' <a href="' . esc_url( SNN_TR_Admin::link( array( 'tab' => 'plugins' ) ) ) . '">' . esc_html__( 'Scan them', 'snn' ) . '</a></p>';
			}
			echo '</section>';
		}
		echo '</div></div>';
	}

	private static function content_panel( array $all, $lang, $name ) {
		/* translators: %s: language */
		echo '<section class="snn-tr-card"><h2>' . esc_html( sprintf( __( 'Content in %s', 'snn' ), $name ) ) . '</h2>';
		self::rows(
			array_map(
				function ( $type, $sum ) use ( $lang ) {
					return array( self::type_name( $type ), 'site' === $type || SNN_TR_Lists::is( $type ) ? '' : self::n( $sum['items'] ), 'site' === $type || SNN_TR_Lists::is( $type ) ? SNN_TR_Admin::link( array( 'doc' => $type, 'lang' => $lang ) ) : SNN_TR_Admin::link( array( 'tab' => 'content', 'type' => $type ) ), $sum );
				},
				array_keys( $all['types'][ $lang ] ),
				$all['types'][ $lang ]
			),
			__( 'Items', 'snn' )
		);
		echo '</section>';
	}

	private static function words_label( $n ) {
		return _n( 'word', 'words', $n, 'snn' );
	}

	/** A bar chart that is a table: array( name, number, address, counts ). */
	private static function rows( array $rows, $number ) {
		echo '<table class="snn-tr-chart has-numbers"><thead><tr><th>' . esc_html__( 'Name', 'snn' ) . '</th><th>' . esc_html( $number ) . '</th><th>' . esc_html__( 'Words', 'snn' ) . '</th><th></th><th>' . esc_html__( 'Translated', 'snn' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			printf(
				'<tr><th scope="row"><a href="%s">%s</a></th><td>%s</td><td>%s</td><td>%s</td><td>%d%%</td></tr>',
				esc_url( $r[2] ),
				esc_html( $r[0] ),
				esc_html( $r[1] ),
				esc_html( self::n( $r[3]['words'] ) ),
				self::bar( $r[3] ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped there.
				(int) self::percent( $r[3] )
			);
		}
		echo '</tbody></table>';
	}

	/* Plugins and themes */

	public static function plugins() {
		$languages = SNN_TR_Languages::for_plugins();
		$own       = SNN_TR_Languages::settings()['default'];
		$waiting   = SNN_TR_Bundles::waiting_packs();
		$first     = isset( $_GET['lang'], $languages[ $_GET['lang'] ] ) ? sanitize_key( $_GET['lang'] ) : key( SNN_TR_Languages::targets() );
		$all       = SNN_TR_Bundles::all();
		$scans     = array();
		$todo      = 0;
		foreach ( $all as $doc => $b ) {
			$scans[ $doc ] = SNN_TR_Bundles::scan_of( $doc );
			$todo         += (int) ( $b['active'] && ( ! $scans[ $doc ] || $scans[ $doc ]['old'] ) );
		}
		?>
		<p class="snn-tr-intro"><?php esc_html_e( 'Translate or reword any text of a plugin or theme, on the website and in the admin area. Your texts are kept apart from the plugin, so an update never overwrites them.', 'snn' ); ?></p>

		<form class="snn-tr-search" role="search">
			<label for="snn-tr-find"><?php esc_html_e( 'Find a text', 'snn' ); ?></label>
			<div>
				<input type="search" id="snn-tr-find" name="s" required placeholder="<?php esc_attr_e( 'Type what you see on the screen, for example Add to cart', 'snn' ); ?>">
				<select name="lang" aria-label="<?php esc_attr_e( 'Language', 'snn' ); ?>">
					<?php foreach ( $languages as $code => $l ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $first, $code ); ?>><?php echo esc_html( $l[0] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="button button-primary"><?php esc_html_e( 'Search', 'snn' ); ?></button>
			</div>
			<div class="snn-tr-found" aria-live="polite"></div>
		</form>

		<div class="snn-tr-tools-row">
			<?php if ( $todo ) : ?>
				<button type="button" class="button" data-tr-scan-all>
					<?php
					/* translators: %d: number of plugins and themes */
					echo esc_html( sprintf( _n( 'Scan %d active plugin or theme', 'Scan %d active plugins and themes', $todo, 'snn' ), $todo ) );
					?>
				</button>
			<?php endif; ?>
			<?php if ( $waiting && current_user_can( 'install_languages' ) ) : ?>
				<button type="button" class="button" data-tr-packs>
					<?php
					/* translators: %d: number of language packs */
					echo esc_html( sprintf( _n( 'Get %d free language pack', 'Get %d free language packs', $waiting, 'snn' ), $waiting ) );
					?>
				</button>
				<span><?php esc_html_e( 'Ready translations by the WordPress community. Get them first, then change what you like.', 'snn' ); ?></span>
			<?php endif; ?>
		</div>
		<div class="snn-tr-status-line" role="status" aria-live="polite"></div>

		<table class="widefat snn-tr-list snn-tr-bundles"><thead><tr><th><?php esc_html_e( 'Plugin or theme', 'snn' ); ?></th>
		<?php
		foreach ( $languages as $code => $l ) {
			echo '<th>' . esc_html( $l[0] ) . ( $code === $own ? '<span>' . esc_html__( 'language of the site', 'snn' ) . '</span>' : '' ) . '</th>';
		}
		echo '<th></th></tr></thead><tbody>';
		foreach ( $all as $doc => $b ) {
			$scan = $scans[ $doc ];
			$info = array( 'theme' === $b['kind'] ? __( 'Theme', 'snn' ) : ( $b['active'] ? __( 'Plugin', 'snn' ) : __( 'Plugin, not active', 'snn' ) ), $b['version'] );
			if ( $scan ) {
				$info[] = self::texts( $scan['texts'] );
				$info[] = self::words( $scan['words'] );
			}
			printf( '<tr data-doc="%s"%s><td><strong>%s</strong><span>%s</span>%s</td>', esc_attr( $doc ), $b['active'] && ( ! $scan || $scan['old'] ) ? ' data-todo' : '', esc_html( $b['name'] ), esc_html( implode( ' · ', array_filter( $info ) ) ), $scan && $scan['old'] ? '<span class="is-changed">' . esc_html__( 'Updated since the scan: scan again to find new texts', 'snn' ) . '</span>' : '' );
			foreach ( $languages as $code => $l ) {
				echo '<td data-label="' . esc_attr( $l[0] ) . '">';
				$count = $scan ? SNN_TR_Bundles::count( $doc, $code ) : null;
				if ( ! $count ) {
					echo '<span>' . esc_html__( 'Not scanned yet', 'snn' ) . '</span>';
				} elseif ( ! $count['total'] ) {
					echo '<span>' . esc_html__( 'No texts', 'snn' ) . '</span>';
				} else {
					$state = array();
					if ( $count['mine'] ) {
						/* translators: %s: number of texts */
						$state[] = sprintf( _n( '%s of yours', '%s of yours', $count['mine'], 'snn' ), self::n( $count['mine'] ) );
						$state[] = $count['open'] ? __( 'not published yet', 'snn' ) : __( 'published', 'snn' );
					} elseif ( $count['open'] ) {
						$state[] = __( 'Unpublished changes', 'snn' );
					} else {
						$state[] = 'en' === $code ? __( 'Original wording', 'snn' ) : ( $count['done'] ? __( 'From its language pack', 'snn' ) : __( 'Not started', 'snn' ) );
					}
					printf(
						'<a href="%s">%s%s / %s<span>%s</span></a>',
						esc_url( SNN_TR_Admin::link( array( 'doc' => $doc, 'lang' => $code ) ) ),
						self::bar( $count, 'is-thin' ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped there.
						esc_html( self::n( $count['done'] ) ),
						esc_html( self::n( $count['total'] ) ),
						esc_html( implode( ', ', $state ) )
					);
				}
				echo '</td>';
			}
			echo '<td class="snn-tr-act"><button type="button" class="button" data-tr-scan>' . esc_html( $scan ? __( 'Scan again', 'snn' ) : __( 'Scan', 'snn' ) ) . '</button></td></tr>';
		}
		echo '</tbody></table>';
		$seen = SNN_TR_Languages::targets() ? count( (array) get_option( SNN_TR_Store::FOUND, array() ) ) : 0;
		if ( $seen ) {
			echo '<p>' . esc_html__( 'Looking for the few texts visitors really see?', 'snn' ) . ' <a href="' . esc_url( SNN_TR_Admin::link( array( 'doc' => 'strings', 'lang' => key( SNN_TR_Languages::targets() ) ) ) ) . '">' . esc_html__( 'Texts seen on your pages', 'snn' ) . '</a></p>';
		}
	}
}

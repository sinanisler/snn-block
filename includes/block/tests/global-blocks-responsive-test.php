<?php
/**
 * Per-screen block styles in Global styles: sparse storage, widest-first @media CSS,
 * canvas_only() scoping, deleted breakpoint pruning, conditional style set merging, and AI abilities.
 * Saves nothing permanently (restores snn_global_styles at the end).
 * Run: SNN_WP_LOAD=/path/wp-load.php php includes/block/tests/global-blocks-responsive-test.php
 */
require getenv( 'SNN_WP_LOAD' ) ?: 'C:/laragon/www/snn-block/wp-load.php';

$pass = 0;
$fail = 0;
function snn_gbr_check( $ok, $what ) {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
}

$backup = get_option( SNN_Global_Styles::OPTION, null );

// 1. Sparse storage: empty values, empty views, and empty entries are pruned.
$v = SNN_Global_Styles::sanitize( array(
	'breakpoints' => array(
		'tablet' => 991,
		'mobile' => 478,
		'extra'  => array(
			array( 'id' => 'bp-lap', 'name' => 'Laptop', 'width' => 1200 ),
		),
	),
	'blocks' => array(
		'snn/section' => array(
			'padding'    => '64px 24px',
			'color_text' => '',
			'responsive' => array(
				'bp-lap' => array( 'padding' => '48px 20px' ),
				'tablet' => array( 'padding' => '40px 16px' ),
				'mobile' => array( 'padding' => '24px 12px', 'color_text' => '' ),
				'bp-gone' => array( 'padding' => '10px' ),
			),
		),
		'snn/div' => array(
			'padding'    => '',
			'responsive' => array(
				'mobile' => array( 'padding' => '' ),
			),
		),
	),
) );

snn_gbr_check( ! isset( $v['blocks']['snn/div'] ), 'sparse: empty block entry is pruned' );
snn_gbr_check( ! isset( $v['blocks']['snn/section']['color_text'] ), 'sparse: empty base field is pruned' );
snn_gbr_check( ! isset( $v['blocks']['snn/section']['responsive']['mobile']['color_text'] ), 'sparse: empty responsive field is pruned' );
snn_gbr_check( ! isset( $v['blocks']['snn/section']['responsive']['bp-gone'] ), 'pruning: unknown/deleted breakpoint is removed' );
snn_gbr_check( '48px 20px' === ( $v['blocks']['snn/section']['responsive']['bp-lap']['padding'] ?? '' ), 'custom breakpoint value is kept' );

// 2. site_css() emits widest-first @media blocks and focus-ring partial overrides cleanly.
$v2 = SNN_Global_Styles::sanitize( array(
	'breakpoints' => array(
		'tablet' => 991,
		'mobile' => 478,
		'extra'  => array(
			array( 'id' => 'bp-lap', 'name' => 'Laptop', 'width' => 1200 ),
		),
	),
	'blocks' => array(
		'site' => array(
			'base_size'  => '16px',
			'responsive' => array(
				'mobile' => array( 'base_size' => '14px' ),
			),
		),
		'link' => array(
			'focus_color' => 'black',
			'responsive'  => array(
				'mobile' => array( 'focus_color' => 'white', 'hover_color_text' => 'white' ),
			),
		),
		'snn/section' => array(
			'padding'    => '64px',
			'responsive' => array(
				'bp-lap' => array( 'padding' => '56px' ),
				'tablet' => array( 'padding' => '40px' ),
				'mobile' => array( 'padding' => '24px' ),
			),
		),
	),
) );
$css = SNN_Global_Styles::site_css( $v2 );
$p_lap = strpos( $css, '@media (max-width:1200px){' );
$p_tab = strpos( $css, '@media (max-width:991px){' );
$p_mob = strpos( $css, '@media (max-width:478px){' );
snn_gbr_check( false !== $p_lap && false !== $p_tab && false !== $p_mob && $p_lap < $p_tab && $p_tab < $p_mob, 'site_css: @media blocks are ordered widest-first (1200 -> 991 -> 478)' );
snn_gbr_check( false !== strpos( $css, '@media (max-width:478px){html{font-size:14px}' ), 'site_css: site.base_size emits html{font-size} inside @media' );
snn_gbr_check( false !== strpos( $css, ':where(a:hover){color:var(--white)}' ), 'site_css: state rule (:hover) emitted inside @media' );
// Focus ring on mobile should NOT re-emit outline-style:solid;outline-width:2px since base already set focus_color.
$mob_css = substr( $css, $p_mob );
snn_gbr_check( false !== strpos( $mob_css, ':where(a:focus-visible){outline-color:var(--white)}' ) && false === strpos( $mob_css, 'outline-style:solid' ), 'site_css: partial focus override in @media skips redundant outline-style/width' );

// 3. canvas_only() scopes @media rules to .editor-styles-wrapper and strips html{font-size} inside @media.
$ref = new ReflectionMethod( 'SNN_Global_Styles', 'canvas_only' );
$ref->setAccessible( true );
$scoped = $ref->invoke( null, $css );
snn_gbr_check( false !== strpos( $scoped, '@media (max-width:991px){:where(.editor-styles-wrapper) :where(.wp-block-snn-section){padding:40px}}' ), 'canvas_only: @media rules are prefixed with :where(.editor-styles-wrapper)' );
snn_gbr_check( false === strpos( substr( $scoped, strpos( $scoped, 'body{' ) ?: 0 ), 'html{font-size' ), 'canvas_only: html{font-size} inside @media is stripped on admin page' );

// 4. Conditional style sets deep-merge responsive views.
$with_sets = SNN_Global_Styles::sanitize( array(
	'blocks' => array(
		'snn/section' => array(
			'padding'    => '64px',
			'responsive' => array(
				'tablet' => array( 'padding' => '48px' ),
				'mobile' => array( 'padding' => '24px' ),
			),
		),
	),
	'sets' => array(
		array(
			'id'         => 's1',
			'name'       => 'Landing',
			'on'         => true,
			'conditions' => array( array( 'type' => 'any', 'values' => array(), 'exclude' => false, 'children' => false ) ),
			'blocks'     => array(
				'snn/section' => array(
					'responsive' => array(
						'mobile' => array( 'padding' => '16px' ),
					),
				),
			),
		),
	),
) );
$resolved = SNN_Style_Sets::resolve( $with_sets, array( 'front' => true, 'blog' => false, 'search' => false, '404' => false, 'post' => 0, 'post_type' => '', 'archive' => array(), 'term' => '' ) );
snn_gbr_check( '64px' === ( $resolved['blocks']['snn/section']['padding'] ?? '' ), 'sets: Desktop padding preserved when set only overrides Mobile' );
snn_gbr_check( '48px' === ( $resolved['blocks']['snn/section']['responsive']['tablet']['padding'] ?? '' ), 'sets: Tablet padding preserved when set only overrides Mobile' );
snn_gbr_check( '16px' === ( $resolved['blocks']['snn/section']['responsive']['mobile']['padding'] ?? '' ), 'sets: Mobile padding overridden by conditional set' );

// 5. AI abilities round-trip responsive block defaults.
wp_set_current_user( 1 );
$upd = wp_get_ability( 'snn/update-global-styles' )->execute( array(
	'blocks' => array(
		'snn/section' => array(
			'responsive' => array(
				'tablet' => array( 'padding' => '36px' ),
			),
		),
	),
) );
snn_gbr_check( ! is_wp_error( $upd ) && '36px' === ( $upd['values']['blocks']['snn/section']['responsive']['tablet']['padding'] ?? '' ), 'abilities: snn/update-global-styles saves blocks.*.responsive.*' );

if ( null === $backup ) {
	delete_option( SNN_Global_Styles::OPTION );
} else {
	update_option( SNN_Global_Styles::OPTION, $backup, false );
}

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );

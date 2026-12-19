<?php
/**
 * Test of the selector states (backlog #17, SNN_Style::sel_state_text(), state_rules() for 'sel:'): the selector is
 * checked and normalised, a child or pseudo-element starts from an empty style, ::before/::after get their Content,
 * a ::before state is not drawn while the block has an overlay, and global classes keep no selector states.
 * The editor's copy (style-props.js selState(), hoverRules()) is checked against the same cases with node.
 *
 *   php includes/block/tests/selector-states-test.php
 */

$wp_load = getenv( 'SNN_WP_LOAD' ) ?: 'D:\\WWW\\LOCAL_SITES\\blocks.local\\wp-load.php';
$_SERVER['HTTP_HOST']   = 'blocks.local';
$_SERVER['SERVER_NAME'] = 'blocks.local';
$_SERVER['REQUEST_URI'] = '/';
require $wp_load;

$pass = 0;
$fail = 0;
function check( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	if ( $ok ) {
		$pass++;
		echo "ok   $name\n";
	} else {
		$fail++;
		echo "FAIL $name $detail\n";
	}
}

// 1. Selectors: allowed ones normalised, the rest refused.
$cases = array(
	'& > svg'                  => '& > svg',
	'&>svg'                    => '& > svg',
	'svg'                      => '& svg',
	':hover'                   => '&:hover',
	'&::after'                 => '&::after',
	':not(:last-child)'        => '&:not(:last-child)',
	'& [type="text"]'          => '& [type="text"]',
	':user-invalid'            => '&:user-invalid',
	'&::file-selector-button'  => '&::file-selector-button',
	'&::part(x)'               => '&::part(x)',
	'& a, b'                   => '& a, & b',
	'& a,&:hover'              => '& a, &:hover',
	':is(.a, .b)'              => '&:is(.a, .b)',
	'&[data-x="a,b"]'          => '&[data-x="a,b"]',
	'&::before::after'         => '',
	'&::after x'               => '',
	'& a,'                     => '',
	'&a'                       => '',
	'&:has(& a)'               => '',
	'&::after{'                => '',
	'& a /*'                   => '',
	'&:hover;x'                => '',
	'& < b'                    => '',
	'& a\\b'                 => '',
	'& a @media'               => '',
	'&'                        => '',
	'&:not(.a'                 => '',
	"& [x='a]"                 => '',
);
foreach ( $cases as $in => $want ) {
	$got = SNN_Style::sel_state_text( $in );
	check( "selector '$in'", $got === $want, "got '$got'" );
}

// 2. Rules.
$a = array(
	'paddingTop' => '20px',
	'color'      => '#ff0000',
	'states'     => array(
		'sel:&::after'        => array( 'content' => '→ "x" </style>', 'base' => array( 'color' => '#ff0000', 'paddingTop' => '20px' ) ),
		'sel:& > svg'         => array( 'base' => array( 'width' => '20px' ) ),
		'sel:&:nth-child(3n)' => array( 'base' => array( 'color' => '#0000ff', 'paddingTop' => '20px' ) ),
		'sel:&::before'       => array(),
		'sel:bad{'            => array( 'base' => array( 'color' => '#000000' ) ),
		'sel:& b, :focus'     => array( 'base' => array( 'color' => '#00ff00' ) ),
	),
);
$a['states'] = SNN_Style::clean_states( $a['states'] );
check( 'bad selector dropped', ! isset( $a['states']['sel:bad{'] ) );
check( 'empty selector state kept', isset( $a['states']['sel:&::before'] ) );
$css = SNN_Style::all_state_rules( $a, array() );
check( 'after: content escaped, values not diffed with the block', false !== strpos( $css, '.%CLASS%::after{content:"→ \\"x\\" \\3c /style>";padding-top:20px;color:#ff0000}' ), $css );
check( 'child rule', false !== strpos( $css, '.%CLASS% > svg{width:20px}' ), $css );
check( 'pseudo-class on the block is diffed with the block', false !== strpos( $css, '.%CLASS%:nth-child(3n){color:#0000ff}' ), $css );
check( 'empty before draws an empty box', false !== strpos( $css, '.%CLASS%::before{content:""}' ), $css );
check( 'no </style in output', false === stripos( $css, '</style' ), $css );

// 3. Overlay: ::before is skipped, ::after still drawn.
$o = array( 'overlayColor' => '#000000', 'states' => SNN_Style::clean_states( array( 'sel:&::before' => array( 'base' => array( 'color' => '#ff0000' ) ), 'sel:&::after' => array() ) ) );
$css = SNN_Style::all_state_rules( $o, array() );
check( 'before skipped with overlay', false === strpos( $css, '.%CLASS%::before{content' ), $css );
check( 'after drawn with overlay', false !== strpos( $css, '.%CLASS%::after{content:""}' ), $css );

// 3b. Comma parts are each scoped; ::before, ::after together take the Content.
$c   = array( 'states' => SNN_Style::clean_states( array( 'sel:& a, &:hover' => array( 'base' => array( 'color' => '#ff0000' ) ), 'sel:&::before, &::after' => array( 'content' => 'x' ) ) ) );
$css = SNN_Style::all_state_rules( $c, array() );
check( 'comma parts scoped', false !== strpos( $css, '.%CLASS% a,.%CLASS%:hover{color:#ff0000}' ), $css );
check( 'before+after content', false !== strpos( $css, '.%CLASS%::before,.%CLASS%::after{content:"x"}' ), $css );

// 4. Tablet value of a child.
$t   = array( 'states' => SNN_Style::clean_states( array( 'sel:& a' => array( 'tablet' => array( 'color' => '#00ff00' ) ) ) ) );
$css = SNN_Style::all_state_rules( $t, array() );
check( 'child tablet rule', false !== strpos( $css, '@media (max-width:' . SNN_Style::view_widths()['tablet'] . 'px){.%CLASS% a{color:#00ff00}}' ), $css );

// 5. Parity with the editor (node): the same selectors and the same base rule.
$js = <<<'JS'
global.window = global; global.snn = { data: { states: {}, styleTable: JSON.parse(process.argv[2]) } };
require(process.argv[3].replace(/editor\/style-props\.js$/, 'controls/color-picker.js')); // the color rule first, as in the editor
require(process.argv[3]);
const p = snn.styleProps, out = {};
for (const t of JSON.parse(process.argv[4])) out[t] = p.selState(t);
const a = JSON.parse(process.argv[5]);
out.__rules = p.stateIds(a).map((id) => p.hoverRules(a, 'X', 'base', false, id)).join('');
console.log(JSON.stringify(out));
JS;
$table = SNN_Style_Props::for_editor();
file_put_contents( '/tmp/snn-sel-parity.js', $js );
$cmd = 'node /tmp/snn-sel-parity.js ' . escapeshellarg( wp_json_encode( $table ) ) . ' ' . escapeshellarg( __DIR__ . '/../editor/style-props.js' ) . ' ' . escapeshellarg( wp_json_encode( array_keys( $cases ) ) ) . ' ' . escapeshellarg( wp_json_encode( $a ) );
$res = json_decode( (string) shell_exec( $cmd ), true );
if ( ! is_array( $res ) ) {
	check( 'node parity ran', false, $cmd );
} else {
	foreach ( $cases as $in => $want ) {
		check( "js selector '$in'", ( $res[ $in ] ?? null ) === $want, 'got ' . var_export( $res[ $in ] ?? null, true ) );
	}
	$php_rules = str_replace( '.%CLASS%', '.X', SNN_Style::all_state_rules( $a, array() ) );
	check( 'js rules match php', $res['__rules'] === $php_rules, "\nphp $php_rules\njs  " . $res['__rules'] );
}

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );

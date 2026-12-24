<?php
/**
 * The style of our blocks: ONE property table (SNN_Style_Props::TABLE). Every property a block can set is a row:
 *
 *   attribute => array( css property or null, type, options, rules )
 *
 * The type decides how the value is checked (check()). The rules (all optional) say when the row is written:
 *
 *   when      'flex', 'grid' or 'box' (flex or grid): the row is written only for that display. Absent: every display.
 *   default   the value written when the stored one is not allowed (for example the display's block).
 *   skip      a value that is not written on the base rule (display: block), but is written in a view rule.
 *   gridWord  flex-start and flex-end become start and end on a grid (grid has no flex words). 'always': on flex too (align self).
 *             'text' is the other way round: not flex and not grid.
 *   with      the key of a width: with that width set and this style empty, the style is solid (an outline, a column rule).
 *   cond      'packs': the row needs a grid, or a flex box that wraps (align content).
 *   extra     declarations written after the row (max width also sets the auto margins).
 *   extraUnless the flag that turns extra off when it is on (max width: maxWidthOff, the Centre the block switch).
 *   compose   a composed row: its css is null and the named composer writes the declarations
 *             ('autoflow', 'placement_column', 'placement_row').
 *
 * The rows are written in the order of the table. Layout rows come first (as the front end always wrote them), then
 * the Style groups' rows, then the composed Style properties (box shadow, transform, filter, gradient).
 *
 * The editor mirrors this file in editor/style-props.js: the same types, rules and composers. The parity test
 * (tests/style-parity.php and tests/style-parity.js) checks that the two agree on the same values.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Style_Props {

	/** Keywords a width or height takes besides a length. */
	const SIZE_WORDS = array( 'auto', 'max-content', 'min-content', 'fit-content' );

	/** The animations of the Animation group: each is the keyframes rule snn-<name> in front/keyframes.css. */
	const ANIMATIONS = array( 'fade-in', 'fade-in-up', 'fade-in-down', 'fade-in-left', 'fade-in-right', 'zoom-in', 'zoom-out', 'slide-in-up', 'float', 'pulse', 'spin', 'bounce', 'shake', 'wiggle', 'blink', 'marquee', 'marquee-reverse' );

	/** The most colour stops a gradient takes (the repeater's list). */
	const MAX_STOPS = 12;

	/** The most background layers a block takes (the repeater's list). */
	const MAX_LAYERS = 8;

	/**
	 * The shape dividers: the inside of an SVG of 1200 by 120, drawn from the top edge down. A bottom divider is the same
	 * shape turned over. The editor gets this list with the table (the 'shapes' rule of shapeTop).
	 */
	const SHAPES = array(
		'wave'        => "<path d='M0,0H1200V46C1000,120 800,110 600,60S200,10 0,70Z'/>",
		'waves'       => "<path opacity='.35' d='M0,0H1200V70C1000,130 820,120 600,85S220,50 0,110Z'/><path opacity='.55' d='M0,0H1200V95C980,60 800,40 600,75S200,120 0,60Z'/><path d='M0,0H1200V40C1000,95 800,85 600,45S200,5 0,45Z'/>",
		'curve'       => "<path d='M0,0Q600,240 1200,0Z'/>",
		'curve-in'    => "<path d='M0,0H1200V120Q600,-120 0,120Z'/>",
		'tilt'        => "<path d='M0,0H1200V120Z'/>",
		'triangle'    => "<path d='M0,0H1200L600,120Z'/>",
		'triangle-in' => "<path d='M0,0H1200V120L600,0L0,120Z'/>",
		'arrow'       => "<path d='M540,0H660L600,60Z'/>",
		'zigzag'      => "<path d='M0,0l50,120l50,-120l50,120l50,-120l50,120l50,-120l50,120l50,-120l50,120l50,-120l50,120l50,-120l50,120l50,-120l50,120l50,-120l50,120l50,-120l50,120l50,-120l50,120l50,-120l50,120l50,-120Z'/>",
		'mountains'   => "<path opacity='.4' d='M0,0H1200V90L1080,50L940,110L760,30L600,100L420,40L240,115L90,60L0,105Z'/><path d='M0,0H1200V40L1050,85L900,25L720,90L520,35L360,80L180,20L0,70Z'/>",
		'steps'       => "<path d='M0,0H1200V20H1000V40H800V60H600V80H400V100H200V120H0Z'/>",
	);

	/** The layout choices (the option lists of the rows below). */
	const DISPLAYS       = array( 'block', 'inline-block', 'inline', 'flex', 'inline-flex', 'grid', 'inline-grid', 'none' );
	const FLEX_DIRECTION = array( 'row', 'row-reverse', 'column', 'column-reverse' );
	const FLEX_WRAP      = array( 'nowrap', 'wrap', 'wrap-reverse' );
	const JUSTIFY        = array( 'flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly' );
	const ALIGN          = array( 'stretch', 'flex-start', 'center', 'flex-end', 'baseline' );
	const ALIGN_CONTENT  = array( 'flex-start', 'center', 'flex-end', 'stretch', 'space-between', 'space-around', 'space-evenly' );
	const JUSTIFY_ITEMS  = array( 'stretch', 'flex-start', 'center', 'flex-end' );
	const GRID_FLOW      = array( 'row', 'column' );
	const ALIGN_SELF     = array( 'auto', 'stretch', 'flex-start', 'center', 'flex-end', 'baseline' );
	const JUSTIFY_SELF   = array( 'stretch', 'flex-start', 'center', 'flex-end' );
	const OVERFLOW       = array( 'visible', 'hidden', 'clip', 'auto', 'scroll' );

	/** attribute => [ css property or null, type, options, rules ]. The order is the order of the declarations. */
	const TABLE = array(
		// The icon and picture settings of the Icon, Button and Image blocks. They are CSS variables on the block: the icon and the
		// picture read them (the blocks' style.css and icons.css), so a hover or a view sets them like any other value.
		'iconSize'       => array( '--snn-icon-size', 'size', array(), array() ),
		'iconColor'      => array( '--snn-icon-color', 'color', array(), array() ),
		'iconGap'        => array( '--snn-icon-gap', 'size', array(), array() ),
		'objectFit'      => array( '--snn-object-fit', 'keyword', array( 'fill', 'contain', 'cover', 'none', 'scale-down' ), array() ),
		'objectPosition' => array( '--snn-object-position', 'text', array(), array() ),
		// The Image block's picture ratio: a variable of its own, so the picture's ratio follows a hover or a view. It is not
		// the block's aspect ratio (the Sizing row, aspect-ratio on the block), which the picture does not read.
		'pictureAspectRatio' => array( '--snn-picture-ratio', 'ratio', array(), array() ),
		// Layout: the display, the flex and grid settings, the item settings, then spacing, colour, width, opacity and overflow.
		'display'          => array( 'display', 'keyword', self::DISPLAYS, array( 'default' => 'block', 'skip' => 'block' ) ),
		'flexDirection'    => array( 'flex-direction', 'keyword', self::FLEX_DIRECTION, array( 'when' => 'flex', 'default' => 'row' ) ),
		'flexWrap'         => array( 'flex-wrap', 'keyword', self::FLEX_WRAP, array( 'when' => 'flex', 'default' => 'nowrap' ) ),
		'gridColumns'      => array( 'grid-template-columns', 'columns', array(), array( 'when' => 'grid' ) ),
		'gridRows'         => array( 'grid-template-rows', 'template', array(), array( 'when' => 'grid' ) ),
		'gridAreas'        => array( 'grid-template-areas', 'areas', array(), array( 'when' => 'grid' ) ),
		'gridAutoColumns'  => array( 'grid-auto-columns', 'template', array(), array( 'when' => 'grid' ) ),
		'gridAutoRows'     => array( 'grid-auto-rows', 'template', array(), array( 'when' => 'grid' ) ),
		'gridAutoFlow'     => array( null, 'keyword', self::GRID_FLOW, array( 'when' => 'grid', 'compose' => 'autoflow' ) ),
		'gridDense'        => array( null, 'flag', array(), array() ),
		'justifyContent'   => array( 'justify-content', 'keyword', self::JUSTIFY, array( 'when' => 'box', 'gridWord' => true ) ),
		'alignItems'       => array( 'align-items', 'keyword', self::ALIGN, array( 'when' => 'box', 'gridWord' => true ) ),
		'justifyItems'     => array( 'justify-items', 'keyword', self::JUSTIFY_ITEMS, array( 'when' => 'grid', 'gridWord' => true ) ),
		'alignContent'     => array( 'align-content', 'keyword', self::ALIGN_CONTENT, array( 'when' => 'box', 'gridWord' => true, 'cond' => 'packs' ) ),
		'gap'              => array( 'gap', 'length', array(), array( 'when' => 'box' ) ),
		'columnGap'        => array( 'column-gap', 'length', array(), array( 'when' => 'box' ) ),
		'rowGap'           => array( 'row-gap', 'length', array(), array( 'when' => 'box' ) ),
		// Masonry: a variable the front script reads (front/masonry.js), so a view or a class can turn it on and off.
		'masonry'          => array( '--snn-masonry', 'onoff', array(), array( 'when' => 'grid' ) ),
		'alignSelf'        => array( 'align-self', 'keyword', self::ALIGN_SELF, array( 'gridWord' => 'always' ) ),
		'justifySelf'      => array( 'justify-self', 'keyword', self::JUSTIFY_SELF, array( 'gridWord' => 'always' ) ),
		'order'            => array( 'order', 'order', array(), array() ),
		'flexGrow'         => array( 'flex-grow', 'flexnumber', array(), array() ),
		'flexShrink'       => array( 'flex-shrink', 'flexnumber', array(), array() ),
		'flexBasis'        => array( 'flex-basis', 'lengthauto', array(), array() ),
		'gridArea'         => array( 'grid-area', 'ident', array(), array() ),
		'columnStart'      => array( null, 'line', array(), array( 'compose' => 'placement_column' ) ),
		'columnSpan'       => array( null, 'span', array(), array() ),
		'rowStart'         => array( null, 'line', array(), array( 'compose' => 'placement_row' ) ),
		'rowSpan'          => array( null, 'span', array(), array() ),
		'backgroundColor'  => array( 'background-color', 'color', array(), array() ),
		'paddingTop'       => array( 'padding-top', 'size', array(), array() ),
		'paddingBottom'    => array( 'padding-bottom', 'size', array(), array() ),
		'maxWidth'         => array( 'max-width', 'size', array(), array( 'extra' => array( array( 'margin-left', 'auto' ), array( 'margin-right', 'auto' ) ), 'extraUnless' => 'maxWidthOff' ) ),
		// Centre the block (the Sizing group's switch). Empty means centred, so every block that has a max width today is unchanged.
		'maxWidthOff'      => array( null, 'flag', array(), array() ),
		'opacity'          => array( 'opacity', 'opacity', array(), array() ),
		'overflow'         => array( 'overflow', 'keyword', self::OVERFLOW, array() ),
		// One axis only: a row that scrolls sideways (a carousel) while the other axis stays as it is.
		'overflowX'        => array( 'overflow-x', 'keyword', self::OVERFLOW, array() ),
		'overflowY'        => array( 'overflow-y', 'keyword', self::OVERFLOW, array() ),
		// Spacing
		'marginTop'         => array( 'margin-top', 'margin', array(), array() ),
		'marginRight'       => array( 'margin-right', 'margin', array(), array() ),
		'marginBottom'      => array( 'margin-bottom', 'margin', array(), array() ),
		'marginLeft'        => array( 'margin-left', 'margin', array(), array() ),
		'paddingLeft'       => array( 'padding-left', 'size', array(), array() ),
		'paddingRight'      => array( 'padding-right', 'size', array(), array() ),
		// Sizing
		'width'             => array( 'width', 'width', array(), array() ),
		'minWidth'          => array( 'min-width', 'size', array(), array() ),
		'height'            => array( 'height', 'width', array(), array() ),
		'minHeight'         => array( 'min-height', 'size', array(), array() ),
		'maxHeight'         => array( 'max-height', 'sizenone', array(), array() ),
		'aspectRatio'       => array( 'aspect-ratio', 'ratio', array(), array() ),
		// Positioning
		'position'          => array( 'position', 'keyword', array( 'static', 'relative', 'absolute', 'fixed', 'sticky' ), array() ),
		'top'               => array( 'top', 'margin', array(), array() ),
		'right'             => array( 'right', 'margin', array(), array() ),
		'bottom'            => array( 'bottom', 'margin', array(), array() ),
		'left'              => array( 'left', 'margin', array(), array() ),
		'zIndex'            => array( 'z-index', 'integer', array(), array() ),
		'scrollSnapAlign'   => array( 'scroll-snap-align', 'keyword', array( 'none', 'start', 'center', 'end' ), array() ),
		// The scrolling box: how its items snap (with Snap align on the items), and its scroll bar (none hides it).
		'scrollSnapType'    => array( 'scroll-snap-type', 'keyword', array( 'none', 'x mandatory', 'x proximity', 'y mandatory', 'y proximity', 'both mandatory' ), array() ),
		'scrollbarWidth'    => array( 'scrollbar-width', 'keyword', array( 'auto', 'thin', 'none' ), array() ),
		// Misc
		'visibility'        => array( 'visibility', 'keyword', array( 'visible', 'hidden', 'collapse' ), array() ),
		'cursor'            => array(
			'cursor',
			'keyword',
			array( 'auto', 'default', 'pointer', 'text', 'move', 'not-allowed', 'grab', 'grabbing', 'wait', 'help', 'crosshair', 'zoom-in', 'zoom-out', 'none' ),
			array(),
		),
		'isolation'         => array( 'isolation', 'keyword', array( 'auto', 'isolate' ), array() ),
		'mixBlendMode'      => array(
			'mix-blend-mode',
			'keyword',
			array( 'normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'color-dodge', 'color-burn', 'hard-light', 'soft-light', 'difference', 'exclusion', 'hue', 'saturation', 'color', 'luminosity' ),
			array(),
		),
		'pointerEvents'     => array( 'pointer-events', 'keyword', array( 'auto', 'none' ), array() ),
		'perspective'       => array( 'perspective', 'sizenone', array(), array() ),
		'perspectiveOrigin' => array( 'perspective-origin', 'text', array(), array() ),
		// Typography
		'color'             => array( 'color', 'color', array(), array() ),
		'fontFamily'        => array( 'font-family', 'family', array(), array() ),
		'fontSize'          => array( 'font-size', 'size', array(), array() ),
		'fontWeight'        => array( 'font-weight', 'keyword', array( 'normal', 'bold', '100', '200', '300', '400', '500', '600', '700', '800', '900' ), array() ),
		'fontStyle'         => array( 'font-style', 'keyword', array( 'normal', 'italic', 'oblique' ), array() ),
		'lineHeight'        => array( 'line-height', 'lineheight', array(), array() ),
		'letterSpacing'     => array( 'letter-spacing', 'lengthnormal', array(), array() ),
		'textAlign'         => array( 'text-align', 'keyword', array( 'left', 'center', 'right', 'justify', 'start', 'end' ), array() ),
		'textTransform'     => array( 'text-transform', 'keyword', array( 'none', 'capitalize', 'uppercase', 'lowercase' ), array() ),
		'textDecoration'    => array( 'text-decoration', 'keyword', array( 'none', 'underline', 'line-through', 'overline' ), array() ),
		'textWrap'          => array( 'text-wrap', 'keyword', array( 'wrap', 'nowrap', 'balance', 'pretty', 'stable' ), array() ),
		'whiteSpace'        => array( 'white-space', 'keyword', array( 'normal', 'nowrap', 'pre', 'pre-wrap', 'pre-line', 'break-spaces' ), array() ),
		'textShadow'        => array( 'text-shadow', 'text', array(), array() ),
		// Text shadow built from parts (composed, see text_shadow()): used when the raw Text shadow above is empty.
		'textShadowX'       => array( null, 'length', array(), array() ),
		'textShadowY'       => array( null, 'length', array(), array() ),
		'textShadowBlur'    => array( null, 'size', array(), array() ),
		'textShadowColor'   => array( null, 'color', array(), array() ),
		// Variable font axes, as CSS writes them: "wght" 650, "wdth" 90.
		'fontVariationSettings' => array( 'font-variation-settings', 'fvs', array(), array() ),
		'writingMode'       => array( 'writing-mode', 'keyword', array( 'horizontal-tb', 'vertical-rl', 'vertical-lr', 'sideways-rl', 'sideways-lr' ), array() ),
		'textOrientation'   => array( 'text-orientation', 'keyword', array( 'mixed', 'upright', 'sideways' ), array() ),
		// Text columns: for a block that is not flex or grid (those ignore them).
		'columnCount'       => array( 'column-count', 'span', array(), array( 'when' => 'text' ) ),
		'columnWidth'       => array( 'column-width', 'size', array(), array( 'when' => 'text' ) ),
		'textColumnGap'     => array( 'column-gap', 'size', array(), array( 'when' => 'text' ) ),
		'columnRuleWidth'   => array( 'column-rule-width', 'size', array(), array( 'when' => 'text' ) ),
		'columnRuleStyle'   => array( 'column-rule-style', 'keyword', array( 'none', 'solid', 'dashed', 'dotted', 'double' ), array( 'when' => 'text', 'with' => 'columnRuleWidth' ) ),
		'columnRuleColor'   => array( 'column-rule-color', 'color', array(), array( 'when' => 'text' ) ),
		// On a block inside text columns: across all of them, and not split over two.
		'columnsSpan'       => array( 'column-span', 'keyword', array( 'none', 'all' ), array() ),
		'breakInside'       => array( 'break-inside', 'keyword', array( 'auto', 'avoid' ), array() ),
		// Background
		'backgroundImage'   => array( 'background-image', 'url', array(), array() ),
		'backgroundSize'    => array( 'background-size', 'keywordlength', array( 'cover', 'contain', 'auto' ), array() ),
		'backgroundPosition' => array( 'background-position', 'text', array(), array() ),
		'backgroundRepeat'  => array( 'background-repeat', 'keyword', array( 'no-repeat', 'repeat', 'repeat-x', 'repeat-y', 'space', 'round' ), array() ),
		// Fixed: the image stays while the page scrolls (parallax look).
		'backgroundAttachment' => array( 'background-attachment', 'keyword', array( 'scroll', 'fixed', 'local' ), array() ),
		'backgroundBlendMode'  => array( 'background-blend-mode', 'keyword', array( 'normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'color', 'luminosity' ), array() ),
		// Overlay colour: a ::before over the background, under the content (with a gradient overlay, the gradient sits on top of it).
		'overlayColor'      => array( null, 'color', array(), array() ),
		// Background layers (composed, a JSON list, see background_layers()): images, gradients and colours over the image above.
		'backgroundLayers'  => array( null, 'layers', array(), array() ),
		// Shape dividers (composed into the ::after, see shapes()): one at the top edge and one at the bottom.
		'shapeTop'          => array( null, 'keyword', array( 'wave', 'waves', 'curve', 'curve-in', 'tilt', 'triangle', 'triangle-in', 'arrow', 'zigzag', 'mountains', 'steps' ), array( 'shapes' => self::SHAPES ) ),
		'shapeTopColor'     => array( null, 'color', array(), array() ),
		'shapeTopHeight'    => array( null, 'size', array(), array() ),
		'shapeTopWidth'     => array( null, 'percentnumber', array(), array() ),
		'shapeTopFlip'      => array( null, 'onoff', array(), array() ),
		'shapeBottom'       => array( null, 'keyword', array( 'wave', 'waves', 'curve', 'curve-in', 'tilt', 'triangle', 'triangle-in', 'arrow', 'zigzag', 'mountains', 'steps' ), array() ),
		'shapeBottomColor'  => array( null, 'color', array(), array() ),
		'shapeBottomHeight' => array( null, 'size', array(), array() ),
		'shapeBottomWidth'  => array( null, 'percentnumber', array(), array() ),
		'shapeBottomFlip'   => array( null, 'onoff', array(), array() ),
		'shapeFront'        => array( null, 'onoff', array(), array() ),
		// Gradient (composed into background-image): where it applies, the type, the colour stops (a JSON list, the repeater)
		// and the angle. The two colour fields from before the repeater are migrated into the stops (engine/migrations.php).
		'gradientApply'     => array( null, 'keyword', array( 'background', 'overlay', 'text', 'mask' ), array() ),
		'gradientType'      => array( null, 'keyword', array( 'linear', 'radial' ), array() ),
		// Radial only: the shape and where it sits, as CSS writes it (circle at 20% 20%, ellipse at top).
		'gradientPosition'  => array( null, 'text', array(), array() ),
		'gradientStops'     => array( null, 'stops', array(), array() ),
		'gradientAngle'     => array( null, 'number', array(), array() ),
		// Border
		'borderWidth'       => array( 'border-width', 'size', array(), array() ),
		// One side: written after Border width, so a side wins over it (a top line only: width 0 and top 1px, or top 1px alone).
		'borderTopWidth'    => array( 'border-top-width', 'size', array(), array() ),
		'borderRightWidth'  => array( 'border-right-width', 'size', array(), array() ),
		'borderBottomWidth' => array( 'border-bottom-width', 'size', array(), array() ),
		'borderLeftWidth'   => array( 'border-left-width', 'size', array(), array() ),
		'borderStyle'       => array( 'border-style', 'keyword', array( 'none', 'solid', 'dashed', 'dotted', 'double' ), array() ),
		'borderColor'       => array( 'border-color', 'color', array(), array() ),
		'borderRadius'      => array( 'border-radius', 'size', array(), array() ),
		// One corner: written after Radius, so a corner wins over it.
		'borderTopLeftRadius'     => array( 'border-top-left-radius', 'size', array(), array() ),
		'borderTopRightRadius'    => array( 'border-top-right-radius', 'size', array(), array() ),
		'borderBottomRightRadius' => array( 'border-bottom-right-radius', 'size', array(), array() ),
		'borderBottomLeftRadius'  => array( 'border-bottom-left-radius', 'size', array(), array() ),
		// Outline: a line outside the border that takes no room.
		'outlineWidth'      => array( 'outline-width', 'size', array(), array() ),
		'outlineStyle'      => array( 'outline-style', 'keyword', array( 'none', 'solid', 'dashed', 'dotted', 'double' ), array( 'with' => 'outlineWidth' ) ),
		'outlineColor'      => array( 'outline-color', 'color', array(), array() ),
		'outlineOffset'     => array( 'outline-offset', 'length', array(), array() ),
		// Clip path: a CSS shape (circle, ellipse, inset, polygon).
		'clipPath'          => array( 'clip-path', 'clip', array(), array() ),
		// Box shadow (composed): x, y, blur, spread and colour
		'boxShadowX'        => array( null, 'length', array(), array() ),
		'boxShadowY'        => array( null, 'length', array(), array() ),
		'boxShadowBlur'     => array( null, 'size', array(), array() ),
		'boxShadowSpread'   => array( null, 'length', array(), array() ),
		'boxShadowColor'    => array( null, 'color', array(), array() ),
		// Transform: the origin is a longhand, the rest is composed into transform
		'transformOrigin'   => array( 'transform-origin', 'text', array(), array() ),
		'translateX'        => array( null, 'length', array(), array() ),
		'translateY'        => array( null, 'length', array(), array() ),
		'rotate'            => array( null, 'number', array(), array() ),
		'scale'             => array( null, 'number', array(), array() ),
		'skewX'             => array( null, 'number', array(), array() ),
		'skewY'             => array( null, 'number', array(), array() ),
		// Filters (composed into filter)
		'filterBlur'        => array( null, 'size', array(), array() ),
		'filterBrightness'  => array( null, 'percentnumber', array(), array() ),
		'filterContrast'    => array( null, 'percentnumber', array(), array() ),
		'filterGrayscale'   => array( null, 'percentnumber', array(), array() ),
		'filterHueRotate'   => array( null, 'number', array(), array() ),
		'filterInvert'      => array( null, 'percentnumber', array(), array() ),
		'filterSaturate'    => array( null, 'percentnumber', array(), array() ),
		'filterSepia'       => array( null, 'percentnumber', array(), array() ),
		// Backdrop filter (composed): what shows through the block is blurred and tinted (a frosted header).
		'backdropBlur'       => array( null, 'size', array(), array() ),
		'backdropSaturate'   => array( null, 'percentnumber', array(), array() ),
		'backdropBrightness' => array( null, 'percentnumber', array(), array() ),
		// Transition: four longhands
		'transitionProperty' => array( 'transition-property', 'keyword', array( 'all', 'opacity', 'transform', 'color', 'background-color', 'box-shadow', 'filter', 'border-color' ), array() ),
		'transitionDuration' => array( 'transition-duration', 'time', array(), array() ),
		'transitionTiming'   => array( 'transition-timing-function', 'keyword', array( 'ease', 'ease-in', 'ease-out', 'ease-in-out', 'linear' ), array() ),
		'transitionDelay'    => array( 'transition-delay', 'time', array(), array() ),
		// Animation (composed into the animation longhands, see animation()): a preset of front/keyframes.css and how it plays.
		// Play state is its own row, so a hover or class state can pause it.
		'animationName'       => array( null, 'keyword', self::ANIMATIONS, array() ),
		'animationDuration'   => array( null, 'time', array(), array() ),
		'animationDelay'      => array( null, 'time', array(), array() ),
		'animationTiming'     => array( null, 'keyword', array( 'ease', 'ease-in', 'ease-out', 'ease-in-out', 'linear' ), array() ),
		'animationIterations' => array( null, 'keyword', array( '1', '2', '3', 'infinite' ), array() ),
		'animationDirection'  => array( null, 'keyword', array( 'normal', 'reverse', 'alternate', 'alternate-reverse' ), array() ),
		'animationFill'       => array( null, 'keyword', array( 'both', 'none', 'forwards', 'backwards' ), array() ),
		'animationPlayState'  => array( 'animation-play-state', 'keyword', array( 'running', 'paused' ), array() ),
	);

	/** The attributes, as the blocks register them: text, empty by default. */
	public static function attributes() {
		static $cache = null;
		if ( null === $cache ) {
			$cache = array();
			foreach ( array_keys( self::TABLE ) as $key ) {
				$cache[ $key ] = array( 'type' => 'string', 'default' => '' );
			}
		}
		return $cache;
	}

	/** The keys (attributes) of the table: the views may set each of them. */
	public static function keys() {
		return array_keys( self::TABLE );
	}

	/** The table for the editor: a list of [ attribute, css property, type, options, rules ]. */
	public static function for_editor() {
		$out = array();
		foreach ( self::TABLE as $key => $spec ) {
			$out[] = array( $key, $spec[0], $spec[1], $spec[2], $spec[3] );
		}
		return $out;
	}

	/**
	 * A value checked for its type. Returns the value to write, or '' when it is not allowed.
	 * A plain number for a length gets px, as the other size fields do.
	 */
	public static function check( $type, $value, array $options = array() ) {
		$v = trim( (string) $value );
		if ( '' === $v ) {
			return '';
		}
		switch ( $type ) {
			case 'keyword':
				return in_array( $v, $options, true ) ? $v : '';
			case 'keywordlength':
				return in_array( $v, $options, true ) ? $v : self::length( $v, false );
			case 'length':
				return self::length( $v, true );
			case 'lengthauto':
				return 'auto' === $v ? $v : self::length( $v, true );
			case 'margin':
				return 'auto' === $v ? $v : self::length( $v, true );
			case 'lengthnormal':
				return 'normal' === $v ? $v : self::length( $v, true );
			case 'size':
				return self::length( $v, false );
			case 'sizenone':
				return 'none' === $v ? $v : self::length( $v, false );
			case 'width':
				return in_array( $v, self::SIZE_WORDS, true ) ? $v : self::length( $v, false );
			case 'lineheight':
				if ( 'normal' === $v || self::is_var( $v ) || preg_match( '/^\d+(\.\d+)?$/', $v ) ) {
					return $v;
				}
				return self::length( $v, false );
			case 'integer':
				return preg_match( '/^-?\d{1,4}$/', $v ) || self::is_var( $v ) ? $v : '';
			case 'order':
				return preg_match( '/^-?\d{1,3}$/', $v ) || self::is_var( $v ) ? $v : '';
			case 'flexnumber':
				return preg_match( '/^\d+(\.\d+)?$/', $v ) || self::is_var( $v ) ? $v : '';
			case 'number':
				return preg_match( '/^-?\d+(\.\d+)?$/', $v ) || self::is_var( $v ) ? $v : '';
			case 'percent':
				return preg_match( '/^\d+(\.\d+)?$/', $v ) && (float) $v <= 100 ? $v : '';
			case 'percentnumber':
				return preg_match( '/^\d+(\.\d+)?$/', $v ) || self::is_var( $v ) ? $v : '';
			case 'opacity':
				if ( self::is_var( $v ) ) {
					return $v;
				}
				return preg_match( '/^\d{1,3}$/', $v ) && (int) $v <= 100 ? (string) ( (int) $v / 100 ) : '';
			case 'ratio':
				return 'auto' === $v || preg_match( '/^\d+(\.\d+)?(\s*\/\s*\d+(\.\d+)?)?$/', $v ) || self::is_var( $v ) ? $v : '';
			case 'time':
				// A plain number is seconds, as the field's unit says.
				if ( preg_match( '/^(\d+(\.\d+)?|\.\d+)$/', $v ) ) {
					return $v . 's';
				}
				return preg_match( '/^\d+(\.\d+)?m?s$/', $v ) || self::is_var( $v ) ? $v : '';
			case 'color':
				return SNN_Style::color( $v );
			case 'text':
				return preg_match( '/^[A-Za-z0-9 .,()%#+\-*\/]{1,200}$/', $v ) ? $v : '';
			case 'fvs':
				return 'normal' === $v || self::is_var( $v ) || preg_match( '/^["\'][A-Za-z]{4}["\']\s+-?\d+(\.\d+)?(\s*,\s*["\'][A-Za-z]{4}["\']\s+-?\d+(\.\d+)?){0,7}$/', $v ) ? $v : '';
			case 'family':
				// A font stack; each part a name or a variable: var(--font-inter), Georgia, serif.
				return strlen( $v ) <= 160 && preg_match( '/^(var\(--[a-z][a-z0-9-]*\)|[A-Za-z0-9 \'"\-]+)(\s*,\s*(var\(--[a-z][a-z0-9-]*\)|[A-Za-z0-9 \'"\-]+))*$/', $v ) ? $v : '';
			case 'url':
				return preg_match( '/^url\(("|\')?(https?:\/\/|\/)[^"\'()\s<>]{1,500}("|\')?\)$/', $v ) ? $v : '';
			case 'template':
				return preg_match( '/^[A-Za-z0-9 .,()%+-]{1,160}$/', $v ) ? $v : '';
			case 'columns':
				// A count from 1 to 12 is that many equal columns; a bare number outside that is not a template.
				if ( preg_match( '/^(1[0-2]|[1-9])$/', $v ) ) {
					return 'repeat(' . $v . ', minmax(0, 1fr))';
				}
				return preg_match( '/^\d+$/', $v ) ? '' : self::check( 'template', $v );
			case 'areas':
				if ( strlen( $v ) > 300 ) {
					return '';
				}
				$row = '"[A-Za-z0-9_.-]+(\s+[A-Za-z0-9_.-]+)*"';
				return preg_match( '/^' . $row . '(\s+' . $row . ')*$/', $v ) ? $v : '';
			case 'ident':
				return preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,39}$/', $v ) ? $v : '';
			case 'line':
				return preg_match( '/^([1-9]\d?|var\(--[a-z][a-z0-9-]*\))$/', $v ) ? $v : '';
			case 'span':
				return preg_match( '/^((1[0-2]|[1-9])|var\(--[a-z][a-z0-9-]*\))$/', $v ) ? $v : '';
			case 'onoff':
				// A switch a view can turn off again: 1 or 0.
				return '1' === $v || 'true' === $v ? '1' : ( '0' === $v || 'false' === $v ? '0' : '' );
			case 'clip':
				return 'none' === $v || ( preg_match( '/^(circle|ellipse|inset|polygon)\([A-Za-z0-9 .,%()+\-*\/]{1,900}\)$/', $v ) && substr_count( $v, '(' ) === substr_count( $v, ')' ) ) ? $v : '';
			case 'flag':
				return '1' === $v || 'true' === $v ? '1' : '';
		}
		return '';
	}

	/** The most characters a view or a state keeps of a value: a list (gradient stops, background layers) needs more than a length. */
	public static function max_length( $key ) {
		$type = self::TABLE[ $key ][1] ?? '';
		return 'layers' === $type ? 8000 : ( 'stops' === $type ? 2000 : ( 'clip' === $type ? 1000 : ( 'url' === $type ? 600 : 300 ) ) );
	}

	/** A variable reference: var(--name). Allowed wherever a value is. */
	public static function is_var( $v ) {
		return (bool) preg_match( '/^var\(--[a-z][a-z0-9-]*\)$/', $v );
	}

	/**
	 * A length as CSS takes it: a number (px when it has no unit), 0, a variable, or any other CSS value made of
	 * value characters (a unit in any case, calc(), clamp(), min(), max(), vw, dvh...). Whether the browser
	 * takes a value for its property is for the browser to say, so a valid value is not refused here. Refused: a
	 * value that could leave its declaration, a word with no number, and a minus sign on an unsigned length.
	 * $signed: negative values allowed.
	 */
	private static function length( $v, $signed ) {
		if ( preg_match( '/^[+-]?(\d+(\.\d+)?|\.\d+)$/', $v ) && '0' !== $v ) {
			$v .= 'px';
		}
		if ( '0' === $v ) {
			return $v;
		}
		if ( ! $signed && '-' === substr( $v, 0, 1 ) ) {
			return '';
		}
		return self::is_css_value( $v ) ? $v : '';
	}

	/**
	 * A CSS value: only the characters a value is written with (letters, digits, spaces and . , % ( ) + - * /), a digit
	 * or a function (so no plain word), no comment, and brackets that close. Nothing here can end a declaration.
	 */
	private static function is_css_value( $v ) {
		if ( strlen( $v ) > 200 || ! preg_match( '/^[A-Za-z0-9 .,%()+*\/-]+$/', $v ) ) {
			return false;
		}
		if ( ! preg_match( '/[0-9(]/', $v ) || false !== strpos( $v, '/*' ) || false !== strpos( $v, '*/' ) ) {
			return false;
		}
		if ( preg_match( '/(expression|url)\s*\(/i', $v ) ) { // Not a length in any browser, and the old CSS ways to run code or fetch a file.
			return false;
		}
		$depth = 0;
		for ( $i = 0, $n = strlen( $v ); $i < $n; $i++ ) {
			if ( '(' === $v[ $i ] ) {
				++$depth;
			} elseif ( ')' === $v[ $i ] ) {
				--$depth;
				if ( $depth < 0 ) {
					return false;
				}
			}
		}
		return 0 === $depth;
	}

	/**
	 * The declarations the table writes for one block, in the table's order, then the composed Style properties (the box
	 * shadow, the transform, the filter and the gradient: last, so a gradient wins over a background image).
	 *
	 * $dyn: the context the dynamic tags read (null: the tags are not filled in). $view: the declarations of a view rule,
	 * where a value that is the base's default is written too (a view may turn a flex base back into a block).
	 *
	 * @return string[] "property:value" strings.
	 */
	public static function declarations( array $a, $dyn = null, $view = false ) {
		if ( is_array( $dyn ) ) {
			$a = self::with_tags( $a, $dyn );
		}
		$display = self::display_of( $a );
		$out     = array();
		foreach ( self::TABLE as $key => $spec ) {
			$rule = $spec[3];
			if ( ! self::applies( $rule, $display, $a ) ) {
				continue;
			}
			if ( isset( $rule['compose'] ) ) {
				foreach ( self::compose( $rule['compose'], $a ) as $declaration ) {
					$out[] = $declaration;
				}
				continue;
			}
			if ( null === $spec[0] ) {
				continue;
			}
			$value = self::check( $spec[1], $a[ $key ] ?? '', $spec[2] );
			// The default size of an image is cover: an image with no size chosen is drawn at cover (the editor's Size choice shows it).
			if ( '' === $value && 'backgroundSize' === $key && '' !== self::check( 'url', $a['backgroundImage'] ?? '' ) ) {
				$value = 'cover';
			}
			// Nothing set: the block type's own align (__align, a Section centres) in a flex box. A grid has none; a view that
			// turns a flex box into a grid says so, or the flex box's align would stay.
			if ( '' === $value && 'alignItems' === $key && ! empty( $a['__align'] ) ) {
				if ( self::is_grid( $display ) ) {
					if ( $view ) {
						$out[] = 'align-items:normal';
					}
					continue;
				}
				$value = $a['__align'];
			}
			// A width with no line style is a solid line.
			if ( '' === $value && isset( $rule['with'] ) && '' !== self::check( self::TABLE[ $rule['with'] ][1], $a[ $rule['with'] ] ?? '' ) ) {
				$value = 'solid';
			}
			if ( '' === $value && isset( $rule['default'] ) ) {
				$value = $rule['default'];
			}
			if ( '' === $value ) {
				continue;
			}
			if ( ! empty( $rule['gridWord'] ) && ( 'always' === $rule['gridWord'] || self::is_grid( $display ) ) ) {
				$value = self::grid_word( $value );
			}
			if ( isset( $rule['skip'] ) && $rule['skip'] === $value && ! $view ) {
				continue;
			}
			$out[] = $spec[0] . ':' . $value;
			// extra: written with the row, unless the flag named by extraUnless is on (max width's auto margins stop with Centre off).
			$extra_off = isset( $rule['extraUnless'] ) && '1' === self::check( 'flag', $a[ $rule['extraUnless'] ] ?? '' );
			foreach ( $rule['extra'] ?? array() as $extra ) {
				// Off is written as 0: a Container is centred by default (SNN_Global_Styles::site_css()).
				$out[] = $extra[0] . ':' . ( $extra_off ? '0' : $extra[1] );
			}
		}
		foreach ( array( self::box_shadow( $a ), self::text_shadow( $a ), self::transform( $a ), self::filter( $a ) ) as $composed ) {
			if ( '' !== $composed ) {
				$out[] = $composed;
			}
		}
		foreach ( self::backdrop( $a ) as $declaration ) {
			$out[] = $declaration;
		}
		foreach ( self::animation( $a ) as $declaration ) {
			$out[] = $declaration;
		}
		// The gradient: the background (Background, or Text, which clips it to the text) or nothing (Overlay, its own rule
		// in overlay()). An overlay needs its box positioned and isolated, so its ::before sits above the background and under the content.
		foreach ( self::gradient( $a ) as $declaration ) {
			$out[] = $declaration;
		}
		foreach ( self::background_layers( $a ) as $declaration ) {
			$out[] = $declaration;
		}
		if ( array() !== self::overlay( $a ) || array() !== self::shapes( $a ) ) {
			$positioned = false;
			foreach ( $out as $declaration ) {
				if ( 0 === strpos( $declaration, 'position:' ) ) {
					$positioned = true;
				}
			}
			if ( ! $positioned ) {
				$out[] = 'position:relative';
			}
			$out[] = 'isolation:isolate';
		}
		return $out;
	}

	/** The display of the block, as the table reads it: a display choice, or block when none is valid. */
	public static function display_of( array $a ) {
		$display = $a['display'] ?? '';
		return in_array( $display, self::DISPLAYS, true ) ? $display : 'block';
	}

	/** True for a grid display (grid and inline grid). */
	public static function is_grid( $display ) {
		return in_array( $display, array( 'grid', 'inline-grid' ), true );
	}

	/** True for a flex display (flex and inline flex). */
	public static function is_flex( $display ) {
		return in_array( $display, array( 'flex', 'inline-flex' ), true );
	}

	/**
	 * Whether a row applies: its 'when' display, and its 'cond'. A flex box that wraps, or any grid, packs its lines (align
	 * content), so the 'packs' condition needs one of them.
	 */
	private static function applies( array $rule, $display, array $a ) {
		if ( isset( $rule['when'] ) && 'text' === $rule['when'] ) {
			return ! self::is_flex( $display ) && ! self::is_grid( $display );
		}
		if ( isset( $rule['when'] ) ) {
			$ok = 'box' === $rule['when'] ? ( self::is_flex( $display ) || self::is_grid( $display ) ) : ( 'flex' === $rule['when'] ? self::is_flex( $display ) : self::is_grid( $display ) );
			if ( ! $ok ) {
				return false;
			}
		}
		if ( isset( $rule['cond'] ) && 'packs' === $rule['cond'] ) {
			$wrap = in_array( $a['flexWrap'] ?? '', self::FLEX_WRAP, true ) ? $a['flexWrap'] : 'nowrap';
			return self::is_grid( $display ) || 'nowrap' !== $wrap;
		}
		return true;
	}

	/** A grid has start and end where flex has flex-start and flex-end: the grid words are written. */
	public static function grid_word( $value ) {
		$words = array(
			'flex-start' => 'start',
			'flex-end'   => 'end',
		);
		return $words[ $value ] ?? $value;
	}

	/** The composed rows: the grid's auto flow, and where an item sits on a grid line (column or row). */
	private static function compose( $name, array $a ) {
		if ( 'autoflow' === $name ) {
			$dense = ! empty( $a['gridDense'] );
			$flow  = in_array( $a['gridAutoFlow'] ?? '', self::GRID_FLOW, true ) ? $a['gridAutoFlow'] : 'row';
			return $dense || 'column' === $flow ? array( 'grid-auto-flow:' . $flow . ( $dense ? ' dense' : '' ) ) : array();
		}
		$line = 'placement_column' === $name ? 'column' : 'row';
		$at   = self::placement( $a[ $line . 'Start' ] ?? '', $a[ $line . 'Span' ] ?? '' );
		return '' === $at ? array() : array( 'grid-' . $line . ':' . $at );
	}

	/**
	 * Where an item sits on a grid line: a start line, a span, or both (start / span N). A start alone places the
	 * item at that line; a span alone spans from the automatic place. '' when neither is set.
	 */
	public static function placement( $start, $span ) {
		$start = self::check( 'line', $start );
		$span  = self::check( 'span', $span );
		if ( '' === $start ) {
			return '' === $span ? '' : 'span ' . $span;
		}
		return $start . ( '' === $span ? '' : ' / span ' . $span );
	}

	/**
	 * The values with their dynamic tags filled in ({featured_image}, {cf_colour}), so a Style value can come from the
	 * post, as the layout values do. The colour stops are JSON: the tags in each stop's colour and position are filled
	 * in, and the list is written back as JSON. A background image whose tag gives a plain address is written as url(...),
	 * the form the image takes.
	 */
	public static function with_tags( array $a, array $dyn ) {
		foreach ( self::TABLE as $key => $spec ) {
			if ( ! isset( $a[ $key ] ) || ! is_string( $a[ $key ] ) || false === strpos( $a[ $key ], '{' ) ) {
				continue;
			}
			if ( 'stops' === $spec[1] ) {
				$list = json_decode( $a[ $key ], true );
				if ( is_array( $list ) ) {
					foreach ( $list as $i => $item ) {
						foreach ( array( 'color', 'stop' ) as $part ) {
							if ( is_array( $item ) && isset( $item[ $part ] ) && is_string( $item[ $part ] ) ) {
								$list[ $i ][ $part ] = trim( SNN_Dynamic_Data::render( $item[ $part ], $dyn, 'plain' ) );
							}
						}
					}
					$a[ $key ] = (string) wp_json_encode( $list );
				}
				continue;
			}
			if ( 'layers' === $spec[1] ) {
				$list = json_decode( $a[ $key ], true );
				foreach ( is_array( $list ) ? $list : array() as $i => $item ) {
					foreach ( array( 'image', 'color' ) as $part ) {
						if ( is_array( $item ) && isset( $item[ $part ] ) && is_string( $item[ $part ] ) && false !== strpos( $item[ $part ], '{' ) ) {
							$value = trim( SNN_Dynamic_Data::render( $item[ $part ], $dyn, 'plain' ) );
							$list[ $i ][ $part ] = 'image' === $part && preg_match( '#^(https?://|/)[^"\'()\s<>]{1,500}$#', $value ) ? 'url(' . $value . ')' : $value;
						}
					}
				}
				$a[ $key ] = is_array( $list ) ? (string) wp_json_encode( $list ) : $a[ $key ];
				continue;
			}
			$value = trim( SNN_Dynamic_Data::render( $a[ $key ], $dyn, 'plain' ) );
			if ( 'url' === $spec[1] && preg_match( '#^(https?://|/)[^"\'()\s<>]{1,500}$#', $value ) ) {
				$value = 'url(' . $value . ')';
			}
			$a[ $key ] = $value;
		}
		return $a;
	}

	/** box-shadow: x, y, blur, spread and colour, each with a default. Empty when no part is set. */
	private static function box_shadow( array $a ) {
		$x      = self::check( 'length', $a['boxShadowX'] ?? '' );
		$y      = self::check( 'length', $a['boxShadowY'] ?? '' );
		$blur   = self::check( 'size', $a['boxShadowBlur'] ?? '' );
		$spread = self::check( 'length', $a['boxShadowSpread'] ?? '' );
		$colour = self::check( 'color', $a['boxShadowColor'] ?? '' );
		if ( '' === $x && '' === $y && '' === $blur && '' === $spread && '' === $colour ) {
			return '';
		}
		return 'box-shadow:' . implode( ' ', array(
			'' === $x ? '0' : $x,
			'' === $y ? '0' : $y,
			'' === $blur ? '0' : $blur,
			'' === $spread ? '0' : $spread,
			'' === $colour ? 'rgba(0,0,0,0.25)' : $colour,
		) );
	}

	/** text-shadow from its parts (x, y, blur, colour). Empty when no part is set, or when the raw Text shadow is set (it wins). */
	private static function text_shadow( array $a ) {
		if ( '' !== self::check( 'text', $a['textShadow'] ?? '' ) ) {
			return '';
		}
		$x      = self::check( 'length', $a['textShadowX'] ?? '' );
		$y      = self::check( 'length', $a['textShadowY'] ?? '' );
		$blur   = self::check( 'size', $a['textShadowBlur'] ?? '' );
		$colour = self::check( 'color', $a['textShadowColor'] ?? '' );
		if ( '' === $x && '' === $y && '' === $blur && '' === $colour ) {
			return '';
		}
		return 'text-shadow:' . implode( ' ', array(
			'' === $x ? '0' : $x,
			'' === $y ? '0' : $y,
			'' === $blur ? '0' : $blur,
			'' === $colour ? 'rgba(0,0,0,0.25)' : $colour,
		) );
	}

	/** transform: translate, rotate, scale and skew, in that order. Empty when no part is set. */
	private static function transform( array $a ) {
		$parts = array();
		$tx    = self::check( 'length', $a['translateX'] ?? '' );
		$ty    = self::check( 'length', $a['translateY'] ?? '' );
		if ( '' !== $tx || '' !== $ty ) {
			$parts[] = 'translate(' . ( '' === $tx ? '0' : $tx ) . ', ' . ( '' === $ty ? '0' : $ty ) . ')';
		}
		$rotate = self::plain_number( $a['rotate'] ?? '' );
		if ( '' !== $rotate ) {
			$parts[] = 'rotate(' . $rotate . 'deg)';
		}
		$scale = self::check( 'number', $a['scale'] ?? '' );
		if ( '' !== $scale ) {
			$parts[] = 'scale(' . $scale . ')';
		}
		$skew_x = self::plain_number( $a['skewX'] ?? '' );
		$skew_y = self::plain_number( $a['skewY'] ?? '' );
		if ( '' !== $skew_x || '' !== $skew_y ) {
			$parts[] = 'skew(' . ( '' === $skew_x ? '0' : $skew_x ) . 'deg, ' . ( '' === $skew_y ? '0' : $skew_y ) . 'deg)';
		}
		return $parts ? 'transform:' . implode( ' ', $parts ) : '';
	}

	/** filter: blur, brightness, contrast, grayscale, invert, saturate, sepia and hue-rotate, in that order. */
	private static function filter( array $a ) {
		$parts = array();
		$blur  = self::check( 'size', $a['filterBlur'] ?? '' );
		if ( '' !== $blur ) {
			$parts[] = 'blur(' . $blur . ')';
		}
		$percent = array(
			'filterBrightness' => 'brightness',
			'filterContrast'   => 'contrast',
			'filterGrayscale'  => 'grayscale',
			'filterInvert'     => 'invert',
			'filterSaturate'   => 'saturate',
			'filterSepia'      => 'sepia',
		);
		foreach ( $percent as $key => $fn ) {
			$v = self::check( 'percentnumber', $a[ $key ] ?? '' );
			if ( '' !== $v ) {
				$parts[] = $fn . '(' . $v . ( self::is_var( $v ) ? '' : '%' ) . ')';
			}
		}
		$hue = self::plain_number( $a['filterHueRotate'] ?? '' );
		if ( '' !== $hue ) {
			$parts[] = 'hue-rotate(' . $hue . 'deg)';
		}
		return $parts ? 'filter:' . implode( ' ', $parts ) : '';
	}

	/**
	 * The animation longhands, when a preset is chosen: the name (snn-<preset>), then the duration (1s), timing (ease),
	 * repeat (1) and fill (both) with their defaults, and the delay and direction when set. Longhands, so the play state
	 * row is never reset. Empty without a preset.
	 */
	private static function animation( array $a ) {
		$name = self::check( 'keyword', $a['animationName'] ?? '', self::ANIMATIONS );
		if ( '' === $name ) {
			return array();
		}
		$one = function ( $key, $type, $allowed, $default ) use ( $a ) {
			$v = self::check( $type, $a[ $key ] ?? '', $allowed );
			return '' === $v ? $default : $v;
		};
		$table = self::TABLE;
		$out   = array(
			'animation-name:snn-' . $name,
			'animation-duration:' . $one( 'animationDuration', 'time', array(), '1s' ),
			'animation-timing-function:' . $one( 'animationTiming', 'keyword', $table['animationTiming'][2], 'ease' ),
			'animation-iteration-count:' . $one( 'animationIterations', 'keyword', $table['animationIterations'][2], '1' ),
			'animation-fill-mode:' . $one( 'animationFill', 'keyword', $table['animationFill'][2], 'both' ),
		);
		$delay = self::check( 'time', $a['animationDelay'] ?? '' );
		if ( '' !== $delay ) {
			$out[] = 'animation-delay:' . $delay;
		}
		$dir = self::check( 'keyword', $a['animationDirection'] ?? '', $table['animationDirection'][2] );
		if ( '' !== $dir ) {
			$out[] = 'animation-direction:' . $dir;
		}
		return $out;
	}

	/** backdrop-filter (and its -webkit- twin for Safari): blur, saturate and brightness. Empty when no part is set. */
	private static function backdrop( array $a ) {
		$parts = array();
		$blur  = self::check( 'size', $a['backdropBlur'] ?? '' );
		if ( '' !== $blur ) {
			$parts[] = 'blur(' . $blur . ')';
		}
		foreach ( array( 'backdropSaturate' => 'saturate', 'backdropBrightness' => 'brightness' ) as $key => $fn ) {
			$v = self::check( 'percentnumber', $a[ $key ] ?? '' );
			if ( '' !== $v ) {
				$parts[] = $fn . '(' . $v . ( self::is_var( $v ) ? '' : '%' ) . ')';
			}
		}
		if ( ! $parts ) {
			return array();
		}
		$value = implode( ' ', $parts );
		return array( '-webkit-backdrop-filter:' . $value, 'backdrop-filter:' . $value );
	}

	/**
	 * background-image: a gradient. Its colour stops are the repeater's list (gradientStops) when it has two or more valid
	 * stops; otherwise the two colour fields from before the repeater, which need both colours (stops default to 0% and 100%).
	 */
	private static function gradient( array $a ) {
		$value = self::gradient_value( $a );
		$apply = $a['gradientApply'] ?? '';
		if ( '' === $value || 'overlay' === $apply ) {
			return array();
		}
		if ( 'mask' === $apply ) {
			// The gradient is the block's mask: black shows, transparent hides (faded edges).
			return array( '-webkit-mask-image:' . $value, 'mask-image:' . $value );
		}
		// On the background, the gradient is drawn over the background image when the block has one.
		$image = 'text' === $apply ? '' : self::check( 'url', $a['backgroundImage'] ?? '' );
		$out   = array( 'background-image:' . $value . ( '' !== $image ? ', ' . $image : '' ) );
		if ( 'text' === $apply ) {
			// The gradient is clipped to the text, and the text itself is transparent so the gradient shows through it.
			array_push( $out, 'background-clip:text', '-webkit-background-clip:text', 'color:transparent' );
		}
		return $out;
	}

	/**
	 * The overlay: the gradient as the ::before of the block (Apply to: Overlay), drawn above the background and under
	 * the content. Its declarations, or an empty array when the block has no overlay. The block's rule carries position
	 * and isolation (declarations()), so the ::before with z-index -1 sits in the block's own stacking context.
	 */
	public static function overlay( array $a ) {
		$value = 'overlay' === ( $a['gradientApply'] ?? '' ) ? self::gradient_value( $a ) : '';
		$color = self::check( 'color', $a['overlayColor'] ?? '' );
		if ( '' === $value && '' === $color ) {
			return array();
		}
		$out = array( 'content:""', 'position:absolute', 'inset:0', 'z-index:-1', 'pointer-events:none', 'border-radius:inherit' );
		if ( '' !== $color ) {
			$out[] = 'background-color:' . $color;
		}
		if ( '' !== $value ) {
			$out[] = 'background-image:' . $value;
		}
		return $out;
	}

	/**
	 * The background layers: a JSON list, the first one on top. Each is { type: image, gradient or color } with its own size,
	 * position, repeat, attachment and blend mode. The block's gradient and its background image stay under them, so every
	 * background property is written here as a list with one entry per image. None with Apply to: Text (the text is the clip).
	 */
	private static function background_layers( array $a ) {
		$list = json_decode( (string) ( $a['backgroundLayers'] ?? '' ), true );
		if ( ! is_array( $list ) || 'text' === ( $a['gradientApply'] ?? '' ) ) {
			return array();
		}
		$t    = self::TABLE;
		$rows = array();
		foreach ( array_slice( array_values( $list ), 0, self::MAX_LAYERS ) as $item ) {
			$image = is_array( $item ) ? self::layer_image( $item ) : '';
			if ( '' === $image || '1' === self::check( 'onoff', $item['off'] ?? '' ) ) {
				continue;
			}
			$picture = 'image' === ( $item['type'] ?? '' );
			$rows[]  = array(
				$image,
				self::either( self::check( 'keywordlength', $item['size'] ?? '', $t['backgroundSize'][2] ), $picture ? 'cover' : 'auto' ),
				self::either( self::layer_position( $item['position'] ?? '' ), $picture ? 'center center' : '0% 0%' ),
				self::either( self::check( 'keyword', $item['repeat'] ?? '', $t['backgroundRepeat'][2] ), $picture ? 'no-repeat' : 'repeat' ),
				self::either( self::check( 'keyword', $item['attachment'] ?? '', $t['backgroundAttachment'][2] ), 'scroll' ),
				self::either( self::check( 'keyword', $item['blend'] ?? '', $t['backgroundBlendMode'][2] ), 'normal' ),
			);
		}
		if ( ! $rows ) {
			return array();
		}
		// Under the layers: the block's gradient and its background image, with the values of the Image section.
		$image = self::check( 'url', $a['backgroundImage'] ?? '' );
		$apply = $a['gradientApply'] ?? '';
		$under = array( 'overlay' === $apply || 'mask' === $apply ? '' : self::gradient_value( $a ), $image );
		foreach ( $under as $value ) {
			if ( '' !== $value ) {
				$rows[] = array(
					$value,
					self::either( self::check( 'keywordlength', $a['backgroundSize'] ?? '', $t['backgroundSize'][2] ), '' !== $image ? 'cover' : 'auto' ),
					self::either( self::layer_position( $a['backgroundPosition'] ?? '' ), '0% 0%' ),
					self::either( self::check( 'keyword', $a['backgroundRepeat'] ?? '', $t['backgroundRepeat'][2] ), 'repeat' ),
					self::either( self::check( 'keyword', $a['backgroundAttachment'] ?? '', $t['backgroundAttachment'][2] ), 'scroll' ),
					self::either( self::check( 'keyword', $a['backgroundBlendMode'] ?? '', $t['backgroundBlendMode'][2] ), 'normal' ),
				);
			}
		}
		$out = array();
		foreach ( array( 'background-image', 'background-size', 'background-position', 'background-repeat', 'background-attachment', 'background-blend-mode' ) as $i => $prop ) {
			$out[] = $prop . ':' . implode( ', ', array_column( $rows, $i ) );
		}
		return $out;
	}

	/** The image of one layer: a picture, a gradient, or a colour as a flat gradient. '' when it is not complete. */
	private static function layer_image( array $item ) {
		switch ( $item['type'] ?? '' ) {
			case 'image':
				return self::check( 'url', self::scalar( $item['image'] ?? '' ) );
			case 'color':
				$colour = self::check( 'color', self::scalar( $item['color'] ?? '' ) );
				return '' === $colour ? '' : 'linear-gradient(' . $colour . ', ' . $colour . ')';
			case 'gradient':
				return self::gradient_value(
					array(
						'gradientType'     => self::scalar( $item['gradient'] ?? '' ),
						'gradientAngle'    => self::scalar( $item['angle'] ?? '' ),
						'gradientPosition' => self::scalar( $item['shape'] ?? '' ),
						'gradientStops'    => wp_json_encode( $item['stops'] ?? array() ),
					)
				);
		}
		return '';
	}

	/** One position: a comma would add an entry to the list, so a value with one is dropped. */
	private static function layer_position( $value ) {
		$v = self::check( 'text', self::scalar( $value ) );
		return false === strpos( $v, ',' ) ? $v : '';
	}

	private static function scalar( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	private static function either( $value, $default ) {
		return '' === $value ? $default : $value;
	}

	/**
	 * The shape dividers: the block's ::after, over the background and under the content (or in front of it). Both edges are
	 * one box: a strip of colour at the top and one at the bottom, cut to the shapes by a mask, so no element is added.
	 */
	public static function shapes( array $a ) {
		$image = array();
		$strip = array();
		$mask  = array();
		$cut   = array();
		$at    = array();
		foreach ( array( 'Top', 'Bottom' ) as $side ) {
			$name = self::check( 'keyword', $a[ 'shape' . $side ] ?? '', self::TABLE['shapeTop'][2] );
			if ( '' === $name ) {
				continue;
			}
			$colour  = self::either( self::check( 'color', $a[ 'shape' . $side . 'Color' ] ?? '' ), '#ffffff' );
			$height  = self::either( self::check( 'size', $a[ 'shape' . $side . 'Height' ] ?? '' ), '80px' );
			$width   = self::either( self::check( 'percentnumber', $a[ 'shape' . $side . 'Width' ] ?? '' ), '100' );
			$width   = self::is_var( $width ) ? $width : $width . '%';
			$image[] = 'linear-gradient(' . $colour . ', ' . $colour . ')';
			$strip[] = '100% ' . $height;
			$mask[]  = self::shape_url( $name, '1' === self::check( 'onoff', $a[ 'shape' . $side . 'Flip' ] ?? '' ), 'Bottom' === $side );
			$cut[]   = $width . ' ' . $height;
			$at[]    = 'center ' . strtolower( $side );
		}
		if ( ! $image ) {
			return array();
		}
		return array(
			'content:""',
			'position:absolute',
			// One pixel over the edge, so no hairline of the background shows between two sections.
			'inset:-1px 0',
			'z-index:' . ( '1' === self::check( 'onoff', $a['shapeFront'] ?? '' ) ? '1' : '-1' ),
			'pointer-events:none',
			'border-radius:inherit',
			'background-image:' . implode( ', ', $image ),
			'background-size:' . implode( ', ', $strip ),
			'background-position:' . implode( ', ', $at ),
			'background-repeat:no-repeat',
			'mask-image:' . implode( ', ', $mask ),
			'mask-size:' . implode( ', ', $cut ),
			'mask-position:' . implode( ', ', $at ),
			'mask-repeat:no-repeat',
		);
	}

	/** A shape as a data address: an SVG stretched to the strip, mirrored (flip) and turned over (the bottom edge). */
	private static function shape_url( $name, $flip, $bottom ) {
		$svg = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1200 120' preserveAspectRatio='none'><g transform='translate(" . ( $flip ? '1200' : '0' ) . ' ' . ( $bottom ? '120' : '0' ) . ') scale(' . ( $flip ? '-1' : '1' ) . ' ' . ( $bottom ? '-1' : '1' ) . ")'>" . self::SHAPES[ $name ] . '</g></svg>';
		return 'url("data:image/svg+xml,' . str_replace( array( '<', '>', '#' ), array( '%3C', '%3E', '%23' ), $svg ) . '")';
	}

	/** The gradient as a CSS image (linear or radial), or '' when it has no two colours. The stops come from the repeater. */
	private static function gradient_value( array $a ) {
		$stops = self::gradient_stops( $a );
		if ( ! $stops ) {
			return '';
		}
		$list = implode( ', ', $stops );
		if ( 'radial' === ( $a['gradientType'] ?? '' ) ) {
			$at = self::check( 'text', $a['gradientPosition'] ?? '' );
			return 'radial-gradient(' . ( '' !== $at ? $at . ', ' : '' ) . $list . ')';
		}
		$angle = self::plain_number( $a['gradientAngle'] ?? '' );
		return 'linear-gradient(' . ( '' === $angle ? '180' : $angle ) . 'deg, ' . $list . ')';
	}

	/**
	 * The repeater's stops, each a colour with an optional position ("colour" or "colour n%"). An invalid stop is dropped;
	 * fewer than two valid stops give none (a gradient needs two colours).
	 */
	private static function gradient_stops( array $a ) {
		$list = json_decode( (string) ( $a['gradientStops'] ?? '' ), true );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $list, 0, self::MAX_STOPS ) as $item ) {
			$colour = is_array( $item ) ? self::check( 'color', $item['color'] ?? '' ) : '';
			if ( '' === $colour ) {
				continue;
			}
			$stop  = self::check( 'percent', $item['stop'] ?? '' );
			$out[] = '' === $stop ? $colour : $colour . ' ' . $stop . '%';
		}
		return count( $out ) >= 2 ? $out : array();
	}

	/** A plain number (no variable, no unit): for the parts that take a unit the composition adds itself. */
	private static function plain_number( $value ) {
		$v = trim( (string) $value );
		return preg_match( '/^-?\d+(\.\d+)?$/', $v ) ? $v : '';
	}
}

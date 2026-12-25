/**
 * SNN tooltips: a name and a very short description when the mouse rests on a control of the block panel,
 * or when a control takes the keyboard focus.
 *
 *   data-snn-tip="key"                          the text of the key, from TIPS below
 *   data-snn-tip-name, data-snn-tip-text        a text made on the spot (an option, a variable, a tag)
 *
 * The bubble is drawn in the body, so the panel's scroll and overflow never cut it off. It sits above its control
 * and turns below it when there is no room above; it stays inside the window and below the admin bar.
 *
 * Loaded in the block editor (see includes/block/layout-blocks.php). Exposes snn.tips.
 * Uses wp.i18n only.
 */
( function ( wp ) {
	const { __ } = wp.i18n;

	/** key: [name, short text]. The name is the label of the control; the text says what it does, in a few words. */
	const TIPS = {
		// Header and tabs
		'view.desktop': [ 'Desktop', 'Base values. Tablet and Mobile inherit from them.' ],
		'view.tablet': [ 'Tablet', 'Values for screens up to {tablet} px.' ],
		'view.mobile': [ 'Mobile', 'Values for screens up to {mobile} px.' ],
		'head.conditions': [ 'Conditions', 'Show this element only when rules hold.' ],
		'head.interactions': [ 'Interactions', 'Run an action when a trigger happens, such as a click.' ],
		'head.animations': [ 'Animations', 'Play animations on the front end.' ],
		'head.hover': [ 'Hover state', 'Style values set now apply when the mouse is over the block. A dot shows the block has one.' ],
		'head.states': [ 'States', 'Style the block in a state: hover, focus, active, or first, last, odd and even. The chip in the ID bar shows the state you edit; the x goes back to Normal. A dot shows the block has state values.' ],
		'tab.content': [ 'Content', 'Tag, layout, query loop and advanced settings.' ],
		'tab.style': [ 'Style', 'Colors, sizes, text, borders and effects.' ],

		// Content tab: groups and element
		'group.element': [ 'Element', 'The HTML tag of this block.' ],
		'tagName': [ 'HTML tag', 'The tag this block is printed as, such as section or div.' ],
		'group.layout': [ 'Layout', 'How the contents are arranged, and the place in the parent.' ],
		'group.query': [ 'Query loop', 'Repeats this block for each post a query finds.' ],
		'group.advanced': [ 'Advanced', 'Classes and extra HTML attributes.' ],

		// Content tab: layout (flex and grid)
		'display': [ 'Display', 'Flex, grid or block: how the contents are laid out.' ],
		'direction': [ 'Direction', 'Which way the flex items run.' ],
		'direction.column': [ 'Column', 'Items stack from top to bottom.' ],
		'direction.row': [ 'Row', 'Items run from left to right.' ],
		'direction.reverse': [ 'Reverse', 'Runs the items the other way round.' ],
		'flexWrap': [ 'Wrap', 'Moves items to a new line when they run out of room.' ],
		'justifyContent': [ 'Justify', 'Spreads the items along the main direction.' ],
		'alignItems': [ 'Align', 'Places the items across the main direction.' ],
		'alignSelf': [ 'Align self', 'Places this block across its parent, overriding Align.' ],
		'alignContent': [ 'Align content', 'Spaces the lines of wrapped items or grid rows.' ],
		'justifyItems': [ 'Justify items', 'Places the grid items along their columns.' ],
		'gridColumns': [ 'Columns', 'How many equal columns the grid has. Sets the template to repeat(n, minmax(0, 1fr)).' ],
		'gridTemplate': [ 'Template', 'Column sizes, such as 1fr 2fr or repeat(4, minmax(0, 1fr)).' ],
		'gridRows': [ 'Rows', 'Sizes of the grid rows, such as auto or 100px.' ],
		'gridAutoColumns': [ 'Auto columns', 'Width of the columns the grid makes by itself.' ],
		'gridAutoRows': [ 'Auto rows', 'Height of the rows the grid makes by itself.' ],
		'gridAreas': [ 'Areas', 'Named grid areas, one row of names per line.' ],
		'gridAutoFlow': [ 'Flow', 'Fills the grid by row or by column.' ],
		'gridDense': [ 'Dense', 'Fills gaps by moving later items back.' ],
		'columnGap': [ 'Column gap', 'Space between the columns.' ],
		'rowGap': [ 'Row gap', 'Space between the rows.' ],
		'order': [ 'Order', 'Position in the parent. Lower numbers come first.' ],
		'flexGrow': [ 'Flex grow', 'How much this block grows into spare room.' ],
		'flexShrink': [ 'Flex shrink', 'How much this block shrinks when room is short.' ],
		'flexBasis': [ 'Flex basis', 'The size before grow and shrink apply.' ],
		'justifySelf': [ 'Justify self', 'Places this block along its grid cell.' ],
		'columnStart': [ 'Column start', 'The grid column this block starts in.' ],
		'columnSpan': [ 'Column span', 'How many grid columns this block covers.' ],
		'rowStart': [ 'Row start', 'The grid row this block starts in.' ],
		'rowSpan': [ 'Row span', 'How many grid rows this block covers.' ],
		'gridArea': [ 'Grid area', 'The name of a grid area from Areas.' ],

		// Content tab: query loop
		'queryLoop': [ 'Query loop', 'Repeats this block for each post the query finds.' ],
		'query': [ 'Query', 'The posts to loop over.' ],
		'queryOff': [ 'Query', 'Turn on Query loop first.' ],
		'querySource': [ 'Repeat for each', 'A post of the query, or one row, picture or related post of a custom field.' ],
		'queryField': [ 'Field', 'The custom field whose entries are shown one by one.' ],
		'orderField': [ 'Field to sort by', 'Dates and numbers sort correctly. Posts without a value are left out.' ],
		'postType': [ 'Post type', 'The kind of content to list, such as posts or pages.' ],
		'orderBy': [ 'Order by', 'The field the posts are sorted by.' ],
		'queryOrder': [ 'Order', 'Ascending (low first) or descending (high first).' ],
		'perPage': [ 'Per page', 'How many posts to show.' ],
		'offset': [ 'Offset', 'How many posts to skip at the start.' ],
		'parent': [ 'Child of', 'Only posts under this parent post ID.' ],
		'ignoreSticky': [ 'Ignore sticky', 'Keeps sticky posts in their normal order.' ],
		'include': [ 'Include posts', 'Only these post IDs, separated by commas.' ],
		'exclude': [ 'Exclude posts', 'Leaves out these post IDs.' ],
		'authorsIn': [ 'Include authors', 'Only posts by these user IDs.' ],
		'authorsOut': [ 'Exclude authors', 'Leaves out posts by these user IDs.' ],
		'taxonomy': [ 'Taxonomy', 'The category or tag system to filter by.' ],
		'termsIn': [ 'Include terms', 'Only posts with these term IDs.' ],
		'termsOut': [ 'Exclude terms', 'Leaves out posts with these term IDs.' ],
		'metaAdd': [ 'Meta query', 'Adds a rule on a custom field.' ],
		'metaKey': [ 'Meta key', 'The custom field name to check.' ],
		'metaCompare': [ 'Compare', 'How the field is compared with the value.' ],
		'metaValue': [ 'Meta value', 'The value to compare the field with.' ],
		'metaType': [ 'Value type', 'Compares the values as text, numbers or dates.' ],
		'metaRemove': [ 'Remove rule', 'Deletes this meta rule.' ],
		'metaRelation': [ 'Rules must match', 'All rules must match, or any one of them.' ],
		'excludeCurrent': [ 'Exclude current', 'Leaves out the post being viewed.' ],
		'isMain': [ 'Main query', 'Uses the page\'s own main query.' ],

		// Content tab: advanced
		'classes': [ 'Classes', 'CSS classes. Press Enter or Space after each one.' ],
		'classRemove': [ 'Remove class', 'Takes this class off the block.' ],
		'noSnippet': [ 'Do not quote', 'Google, Bing and their AI answers do not quote this part. Visitors see it, and the page can still be found (data-nosnippet).' ],
		'attributes': [ 'Attributes', 'Extra HTML attributes, such as data-* or aria-*.' ],
		'attrName': [ 'Attribute name', 'Such as data-role. No on*, class, id or style.' ],
		'attrValue': [ 'Attribute value', 'The value of this attribute.' ],
		'attrAdd': [ 'Add attribute', 'Adds a new name and value row.' ],
		'attrRemove': [ 'Remove attribute', 'Deletes this attribute.' ],

		// Style tab: groups (the rail) and their titles
		'style.layout': [ 'Layout', 'Spacing, sizing, position and misc rules.' ],
		'style.typography': [ 'Typography', 'Text color, font, size, alignment and spacing.' ],
		'style.background': [ 'Background', 'Background color and image.' ],
		'style.gradient': [ 'Gradient', 'A two-color blend for the background.' ],
		'style.border': [ 'Border', 'Border, corner radius and box shadow.' ],
		'style.transform': [ 'Transform', 'Moves, turns, scales and slants the block.' ],
		'style.filters': [ 'Filters', 'Blur and color effects on the block, or on what shows through it.' ],
		'style.motion': [ 'Motion', 'The transition between states, and ready-made animations.' ],
		'style.css': [ 'CSS', 'Your own CSS for this block.' ],
		'sec.spacing': [ 'Spacing', 'Margin, padding and gap.' ],
		'sec.sizing': [ 'Sizing', 'Width, height and their limits.' ],
		'sec.positioning': [ 'Positioning', 'Where the block sits, and its offsets.' ],
		'sec.misc': [ 'Misc', 'Opacity, overflow, cursor and other rules.' ],
		'sec.text': [ 'Text', 'Color, font, weight and style.' ],
		'sec.alignment': [ 'Alignment', 'Text align and text transform.' ],
		'sec.textSpacing': [ 'Spacing', 'Line height and letter spacing.' ],
		'sec.more': [ 'More', 'Decoration and wrapping.' ],
		'sec.textShadow': [ 'Text shadow', 'A shadow behind the letters: x, y, blur and color. Custom shadow takes a full CSS value (several shadows) and wins over the parts.' ],
		'sec.overlay': [ 'Overlay', 'A color layer over the background and under the content, e.g. to darken a photo so text stays readable.' ],
		'sec.layers': [ 'Layers', 'Images, gradients and colors stacked over the background. The first one is on top.' ],
		'sec.video': [ 'Video', 'A video without sound behind the content. Visitors who ask for less motion see the poster image.' ],
		'sec.shapes': [ 'Shape dividers', 'A drawn edge at the top or bottom. Give it the color of the section next to it.' ],
		'sec.outline': [ 'Outline', 'A line outside the border. It takes no room, so nothing moves.' ],
		'sec.clip': [ 'Clip path', 'Cuts the block to a shape. Pick one, or write your own.' ],
		'sec.textColumns': [ 'Text columns', 'Flows the text in columns, as in a newspaper.' ],
		'masonry': [ 'Masonry', 'Items keep their own height and fill the shortest column. The order for reading and the Tab key stays.' ],
		'writingMode': [ 'Writing mode', 'Which way the lines run: across, or up and down.' ],
		'textOrientation': [ 'Letters', 'How letters stand in vertical text: turned, or upright.' ],
		'columnCount': [ 'Columns', 'How many columns, 1 to 12. With a minimum width there are fewer on small screens.' ],
		'columnWidth': [ 'Column width', 'A column is never narrower than this, so phones get one column by themselves.' ],
		'textColumnGap': [ 'Column gap', 'The space between two columns.' ],
		'columnRuleWidth': [ 'Line width', 'A line between the columns.' ],
		'columnRuleStyle': [ 'Line style', 'Solid, dashed, dotted or double.' ],
		'columnRuleColor': [ 'Line color', 'The color of the line between the columns.' ],
		'columnsSpan': [ 'Span in columns', 'On a block inside text columns: All runs across every column, such as a heading.' ],
		'breakInside': [ 'Break inside', 'On a block inside text columns: Avoid keeps it in one column.' ],
		'outlineWidth': [ 'Outline width', 'The thickness of the outline. It is solid unless you choose another style.' ],
		'outlineStyle': [ 'Outline style', 'Solid, dashed, dotted or double.' ],
		'outlineColor': [ 'Outline color', 'The color of the outline.' ],
		'outlineOffset': [ 'Offset', 'The space between the block and its outline. A minus value puts it inside.' ],
		'clipPath': [ 'Shape', 'A CSS shape: circle(), ellipse(), inset() or polygon().' ],
		'shapeTop': [ 'Top shape', 'The shape at the top edge. Click it again to remove it.' ],
		'shapeBottom': [ 'Bottom shape', 'The shape at the bottom edge. Click it again to remove it.' ],
		'shapeFront': [ 'Shapes in front', 'Draws the shapes over the content, such as over an image at the edge.' ],
		'shapeTopColor': [ 'Color', 'Usually the background of the section above.' ],
		'shapeBottomColor': [ 'Color', 'Usually the background of the section below.' ],
		'shapeTopHeight': [ 'Height', 'The height of the shape.' ],
		'shapeBottomHeight': [ 'Height', 'The height of the shape.' ],
		'shapeTopWidth': [ 'Width', 'Over 100% the shape is stretched past the sides.' ],
		'shapeBottomWidth': [ 'Width', 'Over 100% the shape is stretched past the sides.' ],
		'shapeTopFlip': [ 'Mirror', 'Swaps left and right.' ],
		'shapeBottomFlip': [ 'Mirror', 'Swaps left and right.' ],
		'backgroundVideo': [ 'Video file', 'An MP4 or WebM file. Keep it short and small: a few MB.' ],
		'backgroundVideoPoster': [ 'Poster', 'The image shown until the video plays, and instead of it where it does not.' ],
		'backgroundVideoMobile': [ 'Play on phones', 'Off: phones show only the poster and do not load the file.' ],
		'sec.colour': [ 'Color', 'The background color.' ],
		'sec.image': [ 'Image', 'Image, size, focal point, repeat, attachment and blend mode.' ],
		'sec.gradient': [ 'Gradient', 'Type, angle, colors and stops.' ],
		'sec.border': [ 'Border', 'Width, style, color and corner radius.' ],
		'sec.shadow': [ 'Box shadow', 'Offsets, blur, spread and color.' ],
		'sec.transform': [ 'Transform', 'Origin, move, turn, scale and slant.' ],
		'sec.filter': [ 'Filter', 'Blur and color effects.' ],
		'sec.animation': [ 'Animation', 'Plays a ready-made animation: fade, zoom, float, spin, marquee and more. Works in states too, such as play on .is-active or pause on hover.' ],
		'sec.backdrop': [ 'Backdrop filter', 'Blur and tint what shows through the block (frosted glass).' ],
		'sec.transition': [ 'Transition', 'Which properties animate, and how.' ],

		// Style tab: margin and padding boxes, and the common controls
		'margin': [ 'Margin', 'Space outside the block.' ],
		'padding': [ 'Padding', 'Space inside the block, around its contents.' ],
		'boxLink': [ 'Link the four sides', 'One value sets all four sides.' ],
		'boxLinkCorners': [ 'Link the four corners', 'One value rounds all four corners.' ],
		'borderTopLeftRadius': [ 'Top left radius', 'Rounds this corner only. Wins over the common radius.' ],
		'borderTopRightRadius': [ 'Top right radius', 'Rounds this corner only. Wins over the common radius.' ],
		'borderBottomRightRadius': [ 'Bottom right radius', 'Rounds this corner only. Wins over the common radius.' ],
		'borderBottomLeftRadius': [ 'Bottom left radius', 'Rounds this corner only. Wins over the common radius.' ],
		'boxLinkOpposite': [ 'Link the opposite sides', 'Top and bottom move together, and left and right.' ],
		'reset': [ 'Reset', 'Removes this view\'s value. It inherits again.' ],
		'preview': [ 'Preview', 'What the dynamic data shows on this post.' ],

		// Style tab: rows (the property names of the style table)
		'marginTop': [ 'Margin top', 'Space outside the top edge.' ],
		'marginRight': [ 'Margin right', 'Space outside the right edge.' ],
		'marginBottom': [ 'Margin bottom', 'Space outside the bottom edge.' ],
		'marginLeft': [ 'Margin left', 'Space outside the left edge.' ],
		'paddingTop': [ 'Padding top', 'Space inside the top edge.' ],
		'paddingRight': [ 'Padding right', 'Space inside the right edge.' ],
		'paddingBottom': [ 'Padding bottom', 'Space inside the bottom edge.' ],
		'paddingLeft': [ 'Padding left', 'Space inside the left edge.' ],
		'gap': [ 'Gap', 'Space between the items of a flex or grid block.' ],
		'width': [ 'Width', 'How wide the block is.' ],
		'minWidth': [ 'Min. width', 'The narrowest the block can get.' ],
		'maxWidth': [ 'Max. width', 'The widest the block can get.' ],
		'maxWidthCentre': [ 'Centre the block', 'Centres the block when it has a max. width. Off leaves it on the left.' ],
		'height': [ 'Height', 'How tall the block is.' ],
		'minHeight': [ 'Min. height', 'The shortest the block can get.' ],
		'maxHeight': [ 'Max. height', 'The tallest the block can get.' ],
		'aspectRatio': [ 'Aspect ratio', 'Width to height, such as 16 / 9.' ],
		'pictureAspectRatio': [ 'Aspect ratio', 'The picture\'s width to height, such as 16 / 9 or 1.5.' ],
		'position': [ 'Position', 'How the block is placed: static, relative, absolute, fixed or sticky.' ],
		'top': [ 'Top', 'Offset from the top edge of its positioned parent.' ],
		'right': [ 'Right', 'Offset from the right edge of its positioned parent.' ],
		'bottom': [ 'Bottom', 'Offset from the bottom edge of its positioned parent.' ],
		'left': [ 'Left', 'Offset from the left edge of its positioned parent.' ],
		'zIndex': [ 'Z-index', 'Stacking order. Higher shows above lower.' ],
		'scrollSnapAlign': [ 'Snap align', 'Where the block snaps when the page scrolls.' ],
		'opacity': [ 'Opacity', 'How see-through the block is, in percent.' ],
		'overflow': [ 'Overflow', 'What happens to contents that do not fit: visible, hidden, clipped, or a scroll bar (auto when needed, scroll always).' ],
		'animationName': [ 'Animation', 'The animation to play. Marquee moves a row by half its width, for a looping strip with the items written twice.' ],
		'animationIterations': [ 'Repeat', 'How many times it plays. Infinite loops.' ],
		'animationFill': [ 'Fill', 'Both keeps the first frame before it starts and the last after it ends.' ],
		'animationPlayState': [ 'Play state', 'Paused stops it where it is. Set it in the Hover state to pause on hover.' ],
		'backdropBlur': [ 'Backdrop blur', 'Blurs what shows through the block, such as a frosted header. Needs a see-through background.' ],
		'backdropSaturate': [ 'Backdrop saturate', 'Color strength of what shows through, in percent (100 is unchanged).' ],
		'backdropBrightness': [ 'Backdrop brightness', 'Brightness of what shows through, in percent (100 is unchanged).' ],
		'gradientPosition': [ 'Shape and position', 'Radial only: the shape and where it sits, such as circle at 20% 20% or ellipse at top.' ],
		'scrollSnapType': [ 'Snap type', 'On a box that scrolls: its items stop at their Snap align point. x for sideways, y for down.' ],
		'scrollbarWidth': [ 'Scroll bar', 'The scroll bar of a box that scrolls: auto, thin, or none to hide it (it still scrolls).' ],
		'overflowX': [ 'Overflow X', 'Overflow on the horizontal axis only, such as a row of cards that scrolls sideways.' ],
		'overflowY': [ 'Overflow Y', 'Overflow on the vertical axis only, such as a panel that scrolls down.' ],
		'visibility': [ 'Visibility', 'Shows or hides the block. It keeps its space.' ],
		'cursor': [ 'Cursor', 'The mouse pointer shape over the block.' ],
		'isolation': [ 'Isolation', 'Starts a new stacking group for the block.' ],
		'mixBlendMode': [ 'Blend mode', 'How the block mixes with what is behind it.' ],
		'pointerEvents': [ 'Pointer events', 'Whether the block reacts to the mouse.' ],
		'perspective': [ 'Perspective', 'Depth for the 3D transforms of its children.' ],
		'perspectiveOrigin': [ 'Perspective origin', 'The point the perspective looks from.' ],
		'color': [ 'Color', 'The text color.' ],
		'fontFamily': [ 'Font family', 'The typeface of the text.' ],
		'fontSize': [ 'Font size', 'How big the text is.' ],
		'fontWeight': [ 'Font weight', 'How thick the text is.' ],
		'fontStyle': [ 'Font style', 'Normal or italic.' ],
		'lineHeight': [ 'Line height', 'Space between lines of text.' ],
		'letterSpacing': [ 'Letter spacing', 'Space between letters.' ],
		'textAlign': [ 'Text align', 'Left, centre, right or justified text.' ],
		'textTransform': [ 'Text transform', 'Capitals, lower case or capitalised words.' ],
		'textDecoration': [ 'Decoration', 'Underline, overline or line through.' ],
		'textWrap': [ 'Text wrap', 'How lines break: balanced, pretty or normal.' ],
		'whiteSpace': [ 'White space', 'Whether text wraps or stays on one line.' ],
		'textShadow': [ 'Custom shadow', 'A full CSS text-shadow (e.g. 0 2px 4px #0006, 0 0 1px #000). Wins over the x / y / blur / color parts.' ],
		'dynamicSource': [ 'Dynamic source', 'A dynamic tag that replaces the text on the page, e.g. {the_title} or {the_excerpt}. Use ⚡ to pick one.' ],
		'textShadowX': [ 'Shadow x', 'How far the shadow moves right (negative: left).' ],
		'textShadowY': [ 'Shadow y', 'How far the shadow moves down (negative: up).' ],
		'textShadowBlur': [ 'Shadow blur', 'How soft the shadow is. 0 is a hard edge.' ],
		'textShadowColor': [ 'Shadow color', 'The color of the shadow; default is a light black.' ],
		'fontVariationSettings': [ 'Font axes', 'Axes of a variable font, e.g. "wght" 650, "wdth" 90. Font weight lists only the weights the chosen font has.' ],
		'backgroundColor': [ 'Color', 'The background color.' ],
		'backgroundImage': [ 'Image URL', 'The address of the background image, or pick one from the media library.' ],
		'mediaLibrary': [ 'Media library', 'Choose an image from the media library.' ],
		'gradientApply': [ 'Apply to', 'Background draws the gradient behind the content. Overlay draws it above the background and under the content. Text clips it to the text. Mask fades the block itself: where the gradient is transparent the block is hidden.' ],
		'backgroundSize': [ 'Size', 'Cover (the default for an image), contain, auto, or Custom for a length of your own.' ],
		'backgroundPosition': [ 'Position', 'Where the background image sits in the block.' ],
		'backgroundRepeat': [ 'Repeat', 'Whether the image repeats.' ],
		'backgroundAttachment': [ 'Attachment', 'Fixed keeps the image still while the page scrolls (parallax look). Local scrolls with the block\'s own content.' ],
		'backgroundBlendMode': [ 'Blend mode', 'How the image mixes with the background color.' ],
		'overlayColor': [ 'Overlay color', 'A color over the background and under the content. Use a color with transparency, e.g. rgba(0,0,0,0.4).' ],
		'gradientType': [ 'Type', 'Linear or radial blend.' ],
		'gradientAngle': [ 'Angle', 'Direction of a linear gradient, in degrees.' ],
		'borderWidth': [ 'Border width', 'Thickness of the border on every side.' ],
		'borderTopWidth': [ 'Top width', 'Thickness of the top border only. Wins over Border width.' ],
		'borderRightWidth': [ 'Right width', 'Thickness of the right border only. Wins over Border width.' ],
		'borderBottomWidth': [ 'Bottom width', 'Thickness of the bottom border only. Wins over Border width.' ],
		'borderLeftWidth': [ 'Left width', 'Thickness of the left border only. Wins over Border width.' ],
		'borderStyle': [ 'Border style', 'Solid, dashed, dotted and so on.' ],
		'borderColor': [ 'Border color', 'Color of the border.' ],
		'borderRadius': [ 'Radius', 'Rounds the corners.' ],
		'boxShadowX': [ 'Shadow x', 'Horizontal offset of the shadow.' ],
		'boxShadowY': [ 'Shadow y', 'Vertical offset of the shadow.' ],
		'boxShadowBlur': [ 'Shadow blur', 'How soft the shadow edge is.' ],
		'boxShadowSpread': [ 'Shadow spread', 'How far the shadow grows beyond the block.' ],
		'boxShadowColor': [ 'Shadow color', 'Color of the shadow.' ],
		'transformOrigin': [ 'Origin', 'The point the transform turns and scales around.' ],
		'translateX': [ 'Move x', 'Moves the block sideways.' ],
		'translateY': [ 'Move y', 'Moves the block up or down.' ],
		'rotate': [ 'Rotate', 'Turns the block, in degrees.' ],
		'scale': [ 'Scale', 'Makes the block bigger or smaller. 1 is normal size.' ],
		'skewX': [ 'Skew x', 'Slants the block sideways, in degrees.' ],
		'skewY': [ 'Skew y', 'Slants the block up or down, in degrees.' ],
		'filterBlur': [ 'Blur', 'Blurs the block.' ],
		'filterBrightness': [ 'Brightness', 'Lightens or darkens the block, in percent.' ],
		'filterContrast': [ 'Contrast', 'Strengthens or softens the difference of light and dark.' ],
		'filterGrayscale': [ 'Grayscale', 'Turns the colors grey, in percent.' ],
		'filterHueRotate': [ 'Hue rotate', 'Shifts all colors round the color wheel, in degrees.' ],
		'filterInvert': [ 'Invert', 'Turns the colors into their opposites, in percent.' ],
		'filterSaturate': [ 'Saturate', 'Makes the colors stronger or weaker, in percent.' ],
		'filterSepia': [ 'Sepia', 'Gives the block an old-photo tint, in percent.' ],
		'transitionProperty': [ 'Property', 'Which CSS properties animate when they change.' ],
		'transitionDuration': [ 'Duration', 'How long the change takes.' ],
		'transitionTiming': [ 'Timing', 'How the change speeds up and slows down.' ],
		'transitionDelay': [ 'Delay', 'Waits before the change starts.' ],

		// Dynamic data, variables and colour
		'dynamic': [ 'Dynamic data', 'Insert a live value, such as the post title.' ],
		'dynamicSearch': [ 'Search', 'Finds a dynamic data tag by its name.' ],
		'variables': [ 'Variables', 'Insert a color or size variable from the theme.' ],
		'variablesMore': [ 'Colors', 'Color variables, closed for size fields.' ],
		'swatch': [ 'Color', 'The site\'s colors, a color code and the opacity.' ],

		// Block tools: conditions, interactions, GSAP animations
		'conditionAddGroup': [ 'Or group', 'Adds a group. The element shows when any group holds.' ],
		'conditionAdd': [ 'Add condition', 'Adds a rule that must hold within its group.' ],
		'conditionField': [ 'Condition', 'The value to check, such as the post title.' ],
		'conditionLeft': [ 'Name', 'The name to read: a custom field key, a URL parameter, a cookie, a taxonomy or an option.' ],
		'conditionCompare': [ 'Compare', 'How the value is checked, such as equals or contains.' ],
		'conditionValue': [ 'Value', 'The value to check against.' ],
		'conditionRemove': [ 'Remove condition', 'Deletes this condition.' ],
		'interactionAdd': [ 'Add interaction', 'Adds a trigger and an action.' ],
		'interactionRemove': [ 'Remove interaction', 'Deletes this interaction.' ],
		'interactionTrigger': [ 'When', 'The event that starts the action, such as a click.' ],
		'interactionAction': [ 'Do', 'What happens, such as show, hide or animate.' ],
		'interactionState': [ 'Says', 'What a screen reader says about the state. Automatic reads it from the class name: is-open is open or closed, others are on or off.' ],
		'interactionTarget': [ 'On', 'Which element the action applies to.' ],
		'interactionOffset': [ 'At', 'Where on the page it runs: 300 or 300px from the top, 50% of the way down, or 100vh (one window height).' ],
		'interactionDir': [ 'Going', 'Down past it (most uses), or back up past it, for example to undo what going down did.' ],
		'interactionRepeat': [ 'Runs', 'Once: only the first time. Every time: each time it happens again.' ],
		'interactionAttr': [ 'Attribute', 'The HTML attribute to change, for example aria-expanded, data-state, hidden or open. Event handlers (on…) and style are not allowed.' ],
		'interactionAttrValue': [ 'Value', 'The value the attribute gets. Links (href, src) take only safe web addresses.' ],
		'interactionStore': [ 'Storage', 'Kept: stays in this browser until removed. This visit: gone when the tab is closed.' ],
		'interactionKey': [ 'Key', 'The name the value is saved under in the visitor\'s browser: letters, digits, - _ and dots. Nothing is sent to the server.' ],
		'interactionKeyValue': [ 'Value', 'The value saved, or compared. Count up adds 1 to a number each time.' ],
		'interactionIf': [ 'Only if', 'Runs only when this browser storage check holds. With Browser storage: save, it makes things happen once: show a notice only while popup-seen does not exist.' ],
		'interactionEvery': [ 'Every', 'Milliseconds between two runs (5000 is 5 seconds). It waits while the pointer or focus is on the block, and in a background tab.' ],
		'interactionTargetClass': [ 'Target class', 'Every element with this class, such as all the tab buttons.' ],
		'interactionGroup': [ 'Group', 'The classes of the group, separated by spaces. The target keeps one of them.' ],
		'interactionPick': [ 'Set', 'The class of the group to set. The others are removed.' ],
		'interactionTargetId': [ 'ID', 'The ID of the element the action applies to.' ],
		'interactionAnimation': [ 'Animation', 'The animation the action plays.' ],
		'interactionDuration': [ 'Duration', 'How long the animation takes, in milliseconds.' ],
		'interactionDelay': [ 'Delay', 'Waits before the animation starts, in milliseconds.' ],
		'interactionClass': [ 'Class', 'A class the action adds or removes.' ],
		'gsapAnimation': [ 'Animation', 'GSAP animations to play on the front end.' ],
		'gsapSearch': [ 'Search', 'Finds an animation by its name.' ],
		'chipRemove': [ 'Remove', 'Takes this animation off.' ],
		'anim.rewind': [ 'Rewind', 'Back to the start of the animation on the canvas.' ],
		'anim.play': [ 'Play', 'Plays the animation on the canvas. Pause stops it.' ],
		'anim.ruler': [ 'Ruler', 'Click or drag to scrub through the animation.' ],
		'anim.bar': [ 'Animation', 'Drag to move it in time. Drag its right edge to make it longer or shorter.' ],
		'anim.timeline': [ 'Timeline', 'The animations of the top block and of the blocks under it, in time. Each bar is one animation.' ],
		'anim.lane': [ 'Block', 'Click to select this block. Its animation fields show on the right.' ],
		'anim.add': [ 'Add animation', 'Adds an animation to the selected block, after its last one.' ],
		'anim.presets': [ 'Presets', 'Effects that play with this animation, such as fade up or zoom.' ],
		'anim.start': [ 'Start', 'When the animation begins, in seconds from the start of the timeline.' ],
		'anim.duration': [ 'Duration', 'How long the animation takes, in seconds.' ],
		'anim.stagger': [ 'Stagger', 'Plays the inner blocks one after another, this many seconds apart.' ],
		'anim.ease': [ 'Ease', 'How the motion speeds up and slows down.' ],
		'anim.remove': [ 'Remove animation', 'Deletes this animation from the timeline.' ],
		'anim.from': [ 'From', 'The value at the start of the animation. Leave it empty to skip it.' ],
		'anim.to': [ 'To', 'The value at the end of the animation. Leave it empty to skip it.' ],
		'scroll.on': [ 'Scroll Trigger', 'Plays the animation as the block scrolls into view. Off: plays once it is in view.' ],
		'scroll.start': [ 'Start', 'Where the trigger starts, such as top 80% (the block top at 80% of the window).' ],
		'scroll.end': [ 'End', 'Where the trigger ends, such as bottom 20%.' ],
		'scroll.scrub': [ 'Scrub with scroll', 'The animation follows the scroll position instead of playing on its own.' ],
		'scroll.once': [ 'Play once', 'Plays the animation one time, not again when scrolling back.' ],
		'scroll.markers': [ 'Show markers', 'Shows the trigger lines while you check the start and end.' ],
		'scroll.loop': [ 'Loop timeline', 'Repeats the animation. It works only while the Scroll Trigger is off.' ],
	};

	/**
	 * The name and text of a key, translated. Null when the key has no entry. The table's strings are not in __() calls,
	 * so languages/make-js-translations.php reads them from TIPS for the .pot and the JSON files.
	 */
	function textOf( key ) {
		const t = TIPS[ key ];
		// The widths of the Tablet and Mobile views are filled in here (the Global Styles breakpoints).
		return t ? [ __( t[ 0 ], 'snn' ), __( t[ 1 ], 'snn' ).replace( '{tablet}', snn.data.breakpoints.tablet ).replace( '{mobile}', snn.data.breakpoints.mobile ) ] : null;
	}

	/** The attributes of a control whose text is a key. */
	function attr( key ) {
		return key ? { 'data-snn-tip': key } : {};
	}

	/** The attributes of an option (one choice of a row): its own label as the name, the row's text as the description. */
	function optionAttr( label, key ) {
		const t = textOf( key );
		return { 'data-snn-tip-name': label, 'data-snn-tip-text': t ? t[ 1 ] : '' };
	}

	const DELAY = 100; // ms the mouse rests on a control before its tip opens (0.1 s, so it shows fast)
	const GAP = 6; // space between the control and its bubble
	const EDGE = 6; // least space kept between the bubble and the window's edges

	let bubble = null;
	let shown = null; // the control the bubble is open for
	let timer = 0;
	let pointerDown = false; // a click moved the focus: a focus then shows no tip

	function ensureBubble() {
		if ( ! bubble ) {
			bubble = document.createElement( 'div' );
			bubble.className = 'snn-tip';
			bubble.setAttribute( 'role', 'tooltip' );
			document.body.appendChild( bubble );
		}
		return bubble;
	}

	/** The control's name and description, or null when it has none. */
	function contentOf( el ) {
		const key = el.getAttribute( 'data-snn-tip' );
		if ( key ) {
			return textOf( key );
		}
		const name = el.getAttribute( 'data-snn-tip-name' );
		return name ? [ name, el.getAttribute( 'data-snn-tip-text' ) || '' ] : null;
	}

	/**
	 * The inputs of a row (its text field, select, switch, icon buttons and colour swatch) show no tip: the row's title
	 * carries it (Row and ViewRow in controls.js). The V and dynamic data buttons keep theirs.
	 */
	const ROW_INPUT = '.snn-row-control .snn-input, .snn-row-control .snn-select, .snn-row-control .snn-seg-btn, .snn-row-control .snn-switch, .snn-row-control .snn-swatch-btn';

	/** The control under a node (or the node itself) that has a tip. */
	function tipOf( node ) {
		const el = node && node.closest ? node.closest( '[data-snn-tip], [data-snn-tip-name]' ) : null;
		return el && el.matches( ROW_INPUT ) ? null : el;
	}

	/**
	 * Places the bubble: above the control, centred on it. When there is no room above, below it. Then it moves in from
	 * the window's edges, and never goes under the WordPress admin bar.
	 */
	function place( el ) {
		const r = el.getBoundingClientRect();
		const w = bubble.offsetWidth;
		const h = bubble.offsetHeight;
		const vw = document.documentElement.clientWidth;
		const vh = window.innerHeight;
		const bar = document.getElementById( 'wpadminbar' );
		const topLimit = ( bar ? bar.getBoundingClientRect().bottom : 0 ) + EDGE;
		const roomAbove = r.top - GAP - topLimit;
		const roomBelow = vh - EDGE - ( r.bottom + GAP );
		let y = roomAbove >= h || roomAbove >= roomBelow ? r.top - GAP - h : r.bottom + GAP;
		y = Math.max( topLimit, Math.min( y, vh - EDGE - h ) );
		let x = r.left + r.width / 2 - w / 2;
		x = Math.max( EDGE, Math.min( x, vw - EDGE - w ) );
		bubble.style.left = Math.round( x ) + 'px';
		bubble.style.top = Math.round( y ) + 'px';
		bubble.setAttribute( 'data-side', y >= r.bottom ? 'below' : 'above' );
	}

	function hide() {
		clearTimeout( timer );
		timer = 0;
		shown = null;
		if ( bubble ) {
			bubble.classList.remove( 'is-shown' );
		}
	}

	function show( el ) {
		const content = el && el.isConnected ? contentOf( el ) : null;
		if ( ! content || ! content[ 0 ] ) {
			hide();
			return;
		}
		const b = ensureBubble();
		b.textContent = '';
		const name = document.createElement( 'span' );
		name.className = 'snn-tip-name';
		name.textContent = content[ 0 ];
		b.appendChild( name );
		if ( content[ 1 ] ) {
			const text = document.createElement( 'span' );
			text.className = 'snn-tip-text';
			text.textContent = content[ 1 ];
			b.appendChild( text );
		}
		shown = el;
		place( el );
		b.classList.add( 'is-shown' );
	}

	document.addEventListener(
		'mouseover',
		( e ) => {
			const el = tipOf( e.target );
			if ( el && el === shown ) {
				return;
			}
			hide();
			if ( el ) {
				timer = setTimeout( () => show( el ), DELAY );
			}
		},
		true
	);
	document.documentElement.addEventListener( 'mouseleave', hide );
	document.addEventListener( 'mousedown', () => {
		pointerDown = true;
		hide();
	}, true );
	document.addEventListener( 'keydown', () => {
		pointerDown = false;
		hide();
	}, true );
	document.addEventListener( 'scroll', hide, true );
	document.addEventListener( 'focusout', hide, true );
	document.addEventListener(
		'focusin',
		( e ) => {
			hide();
			const el = tipOf( e.target );
			if ( el && ! pointerDown ) {
				show( el );
			}
		},
		true
	);

	snn.tips = {
		TIPS,
		has: ( key ) => Object.prototype.hasOwnProperty.call( TIPS, key ),
		text: textOf,
		attr,
		optionAttr,
		hide,
	};
} )( window.wp );

<?php
/**
 * Container (snn/container): the box inside a section that holds the content. It stacks its children.
 *
 * The engine (../../engine) builds the block from this class. Settings that only this block has go in this folder.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Container_Block extends SNN_Block {

	public static function definition() {
		return array(
			'name'     => 'snn/container',
			'title'    => __( 'Container', 'snn' ),
			'tag'      => 'div',
			'icon'     => 'editor-expand',
			'order'    => 20,
			// Its defaults: a column whose items start at the left at their own width, so a Button is not stretched across the page.
			'layout'   => array(
				'display'       => 'flex',
				'flexDirection' => 'column',
				'alignItems'    => 'flex-start',
			),
			// No starter values. Its width (100% up to the maximum of Block styles) and centring are in the site's stylesheet
			// (SNN_Global_Styles::site_css()), weaker than any value. No gap: spacing is the author's choice.
			'supports' => array(
				'children' => true,
				'loop'     => true,
				// It can be a link: the a tag, with the Link group (a whole card as one link). Without a URL it is a div.
				'link'     => true,
			),
		);
	}
}

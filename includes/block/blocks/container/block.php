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
			// The display and direction it starts with.
			'layout'   => array(
				'display'       => 'flex',
				'flexDirection' => 'column',
			),
			// A new container: full width up to 1200px, centred (max width brings the auto margins), with a gap between its items.
			// Its items start at the left at their own width, so a Button is not stretched across the page.
			'starter'  => array(
				'width'      => '100%',
				'maxWidth'   => '1200px',
				'alignItems' => 'flex-start',
				'gap'        => '20px',
			),
			'starterGlobal' => array(
				// The site's own maximum width applies: the container only needs the auto margins that centre it.
				'max_width' => array(
					'drop' => array( 'maxWidth' ),
					'add'  => array( 'marginLeft' => 'auto', 'marginRight' => 'auto' ),
				),
				'block_gap' => array( 'drop' => array( 'gap' ) ),
			),
			'supports' => array(
				'children' => true,
				'loop'     => true,
				// It can be a link: the a tag, with the Link group (a whole card as one link). Without a URL it is a div.
				'link'     => true,
			),
		);
	}
}

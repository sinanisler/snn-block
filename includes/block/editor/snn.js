/**
 * The SNN editor namespace: the one global of the block editor, window.snn. It loads first (engine/editor-assets.php),
 * and every editor script of the blocks adds to it.
 *
 *   snn.data            what PHP sends (set by the inline script before this file runs):
 *                       controls, blockTools, animation, styleTable, icon, blocks (by folder), definitions (the block list)
 *   snn.controls        the shared controls (controls/controls.js)
 *   snn.tips            the tooltips (controls/tooltips.js)
 *   snn.blockTools      the Conditions, Interactions and Classes editors (controls/block-tools.js)
 *   snn.animationPane   the GSAP pane (controls/animation-pane.js)
 *   snn.iconPicker      the icon picker (controls/icon-picker.js)
 *   snn.linkFields      the Link group (controls/link-fields.js)
 *   snn.styleProps      the Style property checks and declarations (editor/style-props.js)
 *   snn.layoutIcons     the pictures of the layout choices (editor/layout-icons.js)
 *   snn.blocks          each block's editor parts, by block name: snn.registerBlock( 'snn/button', { Pane, Canvas } )
 */
( function ( root ) {
	const snn = ( root.snn = root.snn || {} );
	snn.data = snn.data || {};
	snn.blocks = snn.blocks || {};
	/**
	 * Hydrates each block definition's full attributes map once from the shared schema (sharedAttributes + linkAttributes)
	 * plus the block's own attributes. PHP sends the shared ~160 attribute specs once instead of repeating them per block,
	 * keeping window.snn.data compact at 100+ blocks while downstream scripts still read def.attributes unchanged.
	 */
	if ( snn.data.sharedAttributes && Array.isArray( snn.data.definitions ) ) {
		const cloneVal = function ( v ) {
			if ( Array.isArray( v ) ) {
				return v.map( cloneVal );
			}
			if ( v && typeof v === 'object' ) {
				const copy = {};
				Object.keys( v ).forEach( function ( k ) {
					copy[ k ] = cloneVal( v[ k ] );
				} );
				return copy;
			}
			return v;
		};
		const cloneMap = function ( src ) {
			const out = {};
			Object.keys( src ).forEach( function ( k ) {
				out[ k ] = cloneVal( src[ k ] );
			} );
			return out;
		};
		const shared = snn.data.sharedAttributes;
		const linkAttrs = snn.data.linkAttributes || {};
		snn.data.definitions.forEach( function ( def ) {
			const base = cloneMap( shared );
			base.tagName = { type: 'string', default: def.tag || 'div' };
			base.display = { type: 'string', default: ( def.layout && def.layout.display ) || 'block' };
			base.flexDirection = { type: 'string', default: ( def.layout && def.layout.flexDirection ) || 'row' };
			if ( def.supports && def.supports.link ) {
				Object.assign( base, cloneMap( linkAttrs ) );
			}
			def.attributes = Object.assign( base, def.attributes || {} );
		} );
	}

	/** Adds a block's editor parts (Pane: the Content tab, Canvas: the block on the canvas). Parts given later are added to. */
	snn.registerBlock = function ( name, parts ) {
		snn.blocks[ name ] = Object.assign( {}, snn.blocks[ name ] || {}, parts );
	};
} )( typeof window !== 'undefined' ? window : globalThis );

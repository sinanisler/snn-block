<?php
/**
 * The logo of the website: a field under Settings, General, above WordPress's site icon.
 *
 * It is WordPress's own setting (site_logo, the one of its Site Logo block). That block is not offered while core blocks
 * are off, so without this field there was no place to choose a logo. The tags {get_custom_logo} and
 * {get_custom_logo:url} show it, and the header of the theme.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'snn_site_logo_field' );
function snn_site_logo_field() {
	// WordPress registers the setting for its REST API only.
	register_setting( 'general', 'site_logo', array( 'type' => 'integer', 'sanitize_callback' => fn( $id ) => wp_attachment_is_image( (int) $id ) ? (int) $id : '' ) );
	add_settings_field( 'site_logo', __( 'Logo', 'snn' ), 'snn_site_logo_render', 'general', 'default', array( 'label_for' => 'snn-logo-choose' ) );
}

add_action( 'admin_enqueue_scripts', 'snn_site_logo_assets' );
function snn_site_logo_assets( $page ) {
	if ( 'options-general.php' !== $page ) {
		return;
	}
	wp_enqueue_media();
	wp_add_inline_script(
		'media-editor',
		'jQuery( function ( $ ) {
			var box = $( "#snn-logo" ), frame;
			if ( ! box.length ) { return; }
			function show( id, url ) {
				box.find( "input" ).val( id || "" );
				box.find( "img" ).attr( "src", url || "" ).toggle( !! url );
				box.find( "#snn-logo-remove" ).toggle( !! id );
			}
			box.on( "click", "#snn-logo-choose", function () {
				if ( ! frame ) {
					frame = wp.media( { title: box.data( "title" ), library: { type: "image" }, multiple: false } );
					frame.on( "select", function () {
						var a = frame.state().get( "selection" ).first().toJSON();
						show( a.id, a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url );
					} );
				}
				frame.open();
			} );
			box.on( "click", "#snn-logo-remove", function () { show( 0, "" ); $( "#snn-logo-choose" ).trigger( "focus" ); } );
		} );'
	);
}

function snn_site_logo_render() {
	$id  = (int) get_option( 'site_logo' );
	$url = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
	?>
	<div id="snn-logo" data-title="<?php esc_attr_e( 'Choose a logo', 'snn' ); ?>">
		<p><img src="<?php echo esc_url( (string) $url ); ?>" alt="<?php esc_attr_e( 'The logo now', 'snn' ); ?>" style="max-width:240px;max-height:100px;height:auto;<?php echo $url ? '' : 'display:none'; ?>"></p>
		<input type="hidden" name="site_logo" value="<?php echo $id ? esc_attr( (string) $id ) : ''; ?>">
		<button type="button" class="button" id="snn-logo-choose"><?php esc_html_e( 'Choose a logo', 'snn' ); ?></button>
		<button type="button" class="button" id="snn-logo-remove"<?php echo $id ? '' : ' style="display:none"'; ?>><?php esc_html_e( 'Remove', 'snn' ); ?></button>
		<p class="description"><?php esc_html_e( 'Shown in the header of the theme and by the dynamic tag {get_custom_logo}.', 'snn' ); ?></p>
	</div>
	<?php
}

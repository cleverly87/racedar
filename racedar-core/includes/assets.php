<?php
/**
 * Scripts the plugin provides:
 *   racedar-lookup  A small search-as-you-type box (assets/lookup.js), used by the public forms
 *                   (the theme's script depends on it) and by the admin edit screens.
 *   racedar-admin   Wires the search boxes on the race, athlete and club edit screens.
 */

defined( 'ABSPATH' ) || exit;

function racedar_register_lookup_script() {
	wp_register_script( 'racedar-lookup', RACEDAR_URL . 'assets/lookup.js', array(), RACEDAR_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'racedar_register_lookup_script', 5 ); // before the theme asks for it

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$screen = get_current_screen();
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || ! in_array( $screen->post_type, array( 'race', 'athlete', 'club', 'rd_source' ), true ) ) {
		return;
	}
	racedar_register_lookup_script();
	wp_enqueue_script( 'racedar-admin', RACEDAR_URL . 'assets/admin.js', array( 'racedar-lookup' ), RACEDAR_VERSION, true );
	wp_localize_script( 'racedar-admin', 'racedarAdmin', array(
		'api'   => esc_url_raw( rest_url( 'racedar/v1/' ) ),
		'nonce' => wp_create_nonce( 'wp_rest' ),
	) );
	wp_add_inline_style( 'common', '
		.rd-lookup { position: relative; max-width: 25em; }
		.rd-lookup__list { position: absolute; z-index: 100; left: 0; right: 0; margin: 2px 0 0; padding: 0; list-style: none; background: #fff; border: 1px solid #8c8f94; border-radius: 4px; max-height: 260px; overflow-y: auto; box-shadow: 0 4px 12px rgba(0,0,0,.12); }
		.rd-lookup__list li { padding: 6px 10px; cursor: pointer; margin: 0; }
		.rd-lookup__list li small { display: block; color: #646970; }
		.rd-lookup__list li[aria-selected="true"], .rd-lookup__list li:hover { background: #f0f6fc; }
		.rd-lookup__none { color: #646970; cursor: default !important; }
	' );
} );

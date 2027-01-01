<?php
/**
 * Post types (race, athlete, club, source) and taxonomies (race type, region).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'racedar_register_post_types' );
add_action( 'init', 'racedar_register_taxonomies' );

function racedar_register_post_types() {
	$common = array(
		'show_in_rest' => true,
		'supports'     => array( 'title', 'editor', 'thumbnail', 'revisions' ),
		'map_meta_cap' => true,
	);

	register_post_type( 'race', $common + array(
		'labels'          => racedar_labels( 'Race', 'Races' ),
		'public'          => true,
		'has_archive'     => 'races',
		'rewrite'         => array( 'slug' => 'races', 'with_front' => false ),
		'menu_icon'       => 'dashicons-location-alt',
		'menu_position'   => 20,
		'capability_type' => array( 'race', 'races' ),
	) );

	register_post_type( 'athlete', $common + array(
		'labels'          => racedar_labels( 'Athlete', 'Athletes' ),
		'public'          => true,
		'has_archive'     => 'legends',
		'rewrite'         => array( 'slug' => 'legends', 'with_front' => false ),
		'menu_icon'       => 'dashicons-groups',
		'menu_position'   => 21,
		'capability_type' => array( 'athlete', 'athletes' ),
	) );

	register_post_type( 'club', $common + array(
		'labels'          => racedar_labels( 'Club', 'Clubs' ),
		'public'          => true,
		'has_archive'     => 'clubs',
		'rewrite'         => array( 'slug' => 'clubs', 'with_front' => false ),
		'menu_icon'       => 'dashicons-flag',
		'menu_position'   => 22,
		'capability_type' => array( 'club', 'clubs' ),
	) );

	// Sources are private: visible in the admin only, never on the public site.
	register_post_type( 'rd_source', array(
		'labels'              => racedar_labels( 'Source', 'Sources' ),
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_rest'        => false,
		'menu_icon'           => 'dashicons-rss',
		'menu_position'       => 23,
		'supports'            => array( 'title' ),
		'capability_type'     => array( 'rd_source', 'rd_sources' ),
		'map_meta_cap'        => true,
	) );
}

// Use the classic edit screen for racedar content: the field boxes and the consent check save together.
add_filter( 'use_block_editor_for_post_type', function ( $use, $post_type ) {
	return in_array( $post_type, array( 'race', 'athlete', 'club' ), true ) ? false : $use;
}, 10, 2 );

function racedar_register_taxonomies() {
	register_taxonomy( 'race_type', array( 'race' ), array(
		'labels'            => racedar_labels( 'Race type', 'Race types' ),
		'public'            => true,
		'hierarchical'      => true,
		'show_in_rest'      => true,
		'show_admin_column' => true,
		'rewrite'           => array( 'slug' => 'race-type' ),
		'capabilities'      => array( 'manage_terms' => 'manage_categories', 'edit_terms' => 'manage_categories', 'delete_terms' => 'manage_categories', 'assign_terms' => 'edit_races' ),
	) );

	// Nation > region, e.g. Wales > West Wales.
	register_taxonomy( 'region', array( 'race', 'club', 'athlete', 'rd_source' ), array(
		'labels'            => racedar_labels( 'Region', 'Regions' ),
		'public'            => true,
		'hierarchical'      => true,
		'show_in_rest'      => true,
		'show_admin_column' => true,
		'rewrite'           => array( 'slug' => 'region', 'hierarchical' => true ),
		'capabilities'      => array( 'manage_terms' => 'manage_categories', 'edit_terms' => 'manage_categories', 'delete_terms' => 'manage_categories', 'assign_terms' => 'edit_races' ),
	) );
}

/** Default race types and Welsh regions, created on activation. Safe to run again. */
function racedar_seed_terms() {
	foreach ( array( 'Road', 'Track', 'Cross country', 'Trail', 'Mountain', 'Relay' ) as $type ) {
		if ( ! term_exists( $type, 'race_type' ) ) {
			wp_insert_term( $type, 'race_type' );
		}
	}
	$nations = array(
		'Wales'            => array( 'West Wales', 'South East Wales', 'Valleys', 'Mid Wales', 'North Wales' ),
		'England'          => array(),
		'Scotland'         => array(),
		'Northern Ireland' => array(),
	);
	foreach ( $nations as $nation => $regions ) {
		$parent = term_exists( $nation, 'region' );
		if ( ! $parent ) {
			$parent = wp_insert_term( $nation, 'region' );
		}
		if ( is_wp_error( $parent ) ) {
			continue;
		}
		foreach ( $regions as $region ) {
			if ( ! term_exists( $region, 'region', $parent['term_id'] ) ) {
				wp_insert_term( $region, 'region', array( 'parent' => (int) $parent['term_id'] ) );
			}
		}
	}
}

function racedar_labels( $one, $many ) {
	return array(
		'name'               => $many,
		'singular_name'      => $one,
		'add_new_item'       => "Add new $one",
		'edit_item'          => "Edit $one",
		'new_item'           => "New $one",
		'view_item'          => "View $one",
		'search_items'       => "Search $many",
		'not_found'          => 'Nothing found',
		'all_items'          => "All $many",
		'menu_name'          => $many,
		'parent_item'        => "Parent $one",
	);
}

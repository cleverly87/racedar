<?php
/**
 * Capabilities and roles.
 *  - Administrators and editors get full control of races, athletes, clubs and sources.
 *  - "Race editor": add and edit races and review source drafts only.
 *  - "racedar bot": used by GitHub-run scrapers via the API. Can update sources and create draft races. Cannot publish or delete.
 */

defined( 'ABSPATH' ) || exit;

function racedar_type_caps( $singular, $plural ) {
	return array(
		"edit_{$plural}", "edit_others_{$plural}", "edit_published_{$plural}", "edit_private_{$plural}",
		"publish_{$plural}", "read_private_{$plural}",
		"delete_{$plural}", "delete_others_{$plural}", "delete_published_{$plural}", "delete_private_{$plural}",
	);
}

function racedar_add_roles() {
	$all = array_merge(
		racedar_type_caps( 'race', 'races' ),
		racedar_type_caps( 'athlete', 'athletes' ),
		racedar_type_caps( 'club', 'clubs' ),
		racedar_type_caps( 'rd_source', 'rd_sources' )
	);
	foreach ( array( 'administrator', 'editor' ) as $role_name ) {
		$role = get_role( $role_name );
		if ( $role ) {
			foreach ( $all as $cap ) {
				$role->add_cap( $cap );
			}
			$role->add_cap( 'racedar_manage' );
		}
	}

	remove_role( 'race_editor' );
	add_role( 'race_editor', 'Race editor', array_fill_keys( array_merge(
		array( 'read', 'upload_files', 'edit_races', 'edit_others_races', 'edit_published_races', 'publish_races', 'read_private_races', 'delete_races', 'edit_rd_sources', 'edit_others_rd_sources', 'edit_published_rd_sources' )
	), true ) );

	remove_role( 'racedar_bot' );
	add_role( 'racedar_bot', 'racedar bot', array(
		'read'                      => true,
		'racedar_bot'               => true,
		'edit_races'                => true, // create and edit own drafts only
		'edit_rd_sources'           => true,
		'edit_others_rd_sources'    => true,
		'edit_published_rd_sources' => true,
	) );
}

// Re-apply roles when the plugin version changes (new capabilities in updates).
add_action( 'admin_init', function () {
	if ( get_option( 'racedar_roles_version' ) !== RACEDAR_VERSION ) {
		racedar_add_roles();
		racedar_seed_terms();
		racedar_create_pages(); // adds any new pages; existing ones are left alone
		flush_rewrite_rules();  // picks up new short links such as /go/
		update_option( 'racedar_roles_version', RACEDAR_VERSION );
	}
} );

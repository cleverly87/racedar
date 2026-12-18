<?php
/**
 * WP-CLI commands.
 *
 *   wp racedar import <clubs|sources|races|athletes> <file.csv> [--dry-run]
 *   wp racedar check [<source-id>]     Run the source checker now (all due sources, or one).
 */

defined( 'ABSPATH' ) || exit;

WP_CLI::add_command( 'racedar import', function ( $args, $assoc ) {
	list( $type, $file ) = array_pad( $args, 2, '' );
	if ( ! $type || ! $file || ! file_exists( $file ) ) {
		WP_CLI::error( 'Usage: wp racedar import <clubs|sources|races|athletes> <file.csv> [--dry-run]' );
	}
	$dry    = isset( $assoc['dry-run'] );
	$report = racedar_import( $type, $file, $dry );
	if ( is_wp_error( $report ) ) {
		WP_CLI::error( $report->get_error_message() );
	}
	foreach ( $report['problems'] as $p ) {
		WP_CLI::warning( $p );
	}
	$verb = $dry ? 'Would create' : 'Created';
	WP_CLI::success( sprintf( '%s %d, %s %d, skipped %d%s.', $verb, $report['created'], $dry ? 'would update' : 'updated', $report['updated'], $report['skipped'], $dry ? ' (dry run: nothing changed)' : '' ) );
} );

WP_CLI::add_command( 'racedar check', function ( $args ) {
	if ( ! empty( $args[0] ) ) {
		$r = racedar_check_source( absint( $args[0] ) );
		WP_CLI::log( sprintf( '%s: %s %s', get_the_title( absint( $args[0] ) ), $r['health'], $r['error'] ) );
		return;
	}
	racedar_check_due_sources();
	WP_CLI::success( 'Checker run complete. See Sources in the admin for results.' );
} );
